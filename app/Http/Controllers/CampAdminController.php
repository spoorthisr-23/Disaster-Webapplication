<?php

namespace App\Http\Controllers;

use App\Http\Requests\CampAdmin\AssignCampVolunteerRequest;
use App\Http\Requests\CampAdmin\UpdateCampSosStatusRequest;
use App\Models\CampInventory;
use App\Models\CampInventoryMovement;
use App\Models\CampRecommendation;
use App\Models\DisasterEvent;
use App\Models\EmergencyRequest;
use App\Models\Resource;
use App\Models\Shelter;
use App\Models\SupplyRequest;
use App\Models\SupplyRequestItem;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerAttendance;
use App\Models\VolunteerAssignment;
use App\Models\VolunteerTask;
use App\Http\Requests\Management\NearbyVolunteersRequest;
use App\Services\CampAdminNotificationService;
use App\Services\EmergencyAlertService;
use App\Services\NearbyVolunteerService;
use App\Services\SimulationScenarioService;
use App\Services\VolunteerDispatchService;
use App\Services\VolunteerVerificationService;
use App\Support\GeoDistance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CampAdminController extends Controller
{
    private const LOW_STOCK_THRESHOLD = 50;
    private const NEARBY_RADIUS_KM = 100.0;

    public function __construct(
        private readonly VolunteerVerificationService $verificationService,
        private readonly CampAdminNotificationService $notificationService,
    ) {
    }

    /**
     * Resolve ONLY the shelter assigned to the authenticated Camp Admin.
     */
    private function resolveAssignedCamp(Request $request): Shelter
    {
        return Shelter::with('organization')
            ->where('shelter_id', (int) $request->user()->shelter_id)
            ->firstOrFail();
    }

    /**
     * Camp-scoped overview metrics and recent camp activities.
     */
    public function overview(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);
        $campId = $camp->shelter_id;

        $assignedVolunteerIds = $this->campVolunteerIds($campId);
        $checkedInCount = VolunteerAttendance::where('shelter_id', $campId)
            ->whereIn('status', ['checked_in', 'on_duty'])
            ->count();

        $activeTasksCount = VolunteerTask::where('shelter_id', $campId)
            ->whereIn('status', ['PENDING', 'IN_PROGRESS', 'pending', 'in_progress'])
            ->count();

        $pendingSupplyCount = SupplyRequest::where('shelter_id', $campId)
            ->whereIn('status', ['PENDING_REVIEW', 'pending'])
            ->count();

        $lowStockCount = CampInventory::where('shelter_id', $campId)
            ->whereRaw('(quantity - COALESCE(reserved_quantity, 0)) <= ?', [self::LOW_STOCK_THRESHOLD])
            ->count();

        $pendingSosCount = EmergencyRequest::where('shelter_id', $campId)
            ->whereNotIn('request_type', ['shelter_expansion', 'new_shelter_request'])
            ->whereNotIn('status', ['cancelled'])
            ->whereIn('status', ['submitted', 'pending', 'pending_approval'])
            ->count();

        $capacity = max(1, (int) $camp->capacity);
        $occupancy = (int) $camp->current_occupancy;

        return response()->json([
            'camp' => $this->formatCamp($camp),
            'metrics' => [
                'capacity' => (int) $camp->capacity,
                'current_occupancy' => $occupancy,
                'available_capacity' => max(0, (int) $camp->capacity - $occupancy),
                'occupancy_percent' => min(100, (int) round(($occupancy / $capacity) * 100)),
                'assigned_volunteers_count' => count($assignedVolunteerIds),
                'checked_in_volunteers_count' => $checkedInCount,
                'active_camp_activities' => $activeTasksCount,
                'pending_resource_requests' => $pendingSupplyCount,
                'low_stock_alerts' => $lowStockCount,
                'relevant_pending_sos' => $pendingSosCount,
                'unread_notifications_count' => $this->campNotificationsFor($request->user(), $camp, true)->count(),
            ],
            'recent_activities' => array_slice($this->buildCampActivityFeed($camp, 5), 0, 10),
        ]);
    }

    /**
     * Assigned camp details.
     */
    public function campInfo(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);

        return response()->json(['camp' => $this->formatCamp($camp)]);
    }

    /**
     * Update permitted camp-level contact and facility flags ONLY.
     */
    public function updateCampInfo(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);

        $validated = $request->validate([
            'contact_person' => ['nullable', 'string', 'max:100'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'has_food' => ['sometimes', 'boolean'],
            'has_water' => ['sometimes', 'boolean'],
            'has_medical' => ['sometimes', 'boolean'],
        ]);

        $camp->update($validated);

        return response()->json([
            'message' => 'Assigned camp information updated.',
            'camp' => $this->formatCamp($camp->fresh('organization')),
        ]);
    }

    /**
     * Occupancy details and historical capacity requests for this camp.
     */
    public function occupancy(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);

        $capacityRequests = EmergencyRequest::where('shelter_id', $camp->shelter_id)
            ->where(function ($q) {
                $q->where('request_type', 'shelter_expansion')
                    ->orWhere('request_type', 'like', '%Shelter%');
            })
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        return response()->json([
            'camp' => $this->formatCamp($camp),
            'capacity_requests' => $capacityRequests,
        ]);
    }

    /**
     * Update current occupancy strictly within registered camp capacity.
     */
    public function updateOccupancy(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);

        $validated = $request->validate([
            'current_occupancy' => ['required', 'integer', 'min:0'],
        ]);

        $newOcc = (int) $validated['current_occupancy'];
        if ($newOcc > (int) $camp->capacity) {
            return response()->json([
                'message' => "Occupancy cannot exceed registered camp capacity ({$camp->capacity}). Submit a capacity request instead.",
                'errors' => ['current_occupancy' => ["Maximum allowed occupancy is {$camp->capacity}."]],
            ], 422);
        }

        $nextStatus = $camp->status === 'CLOSED'
            ? 'CLOSED'
            : ($newOcc >= (int) $camp->capacity ? 'FULL' : 'OPEN');

        $camp->update([
            'current_occupancy' => $newOcc,
            'status' => $nextStatus,
        ]);

        return response()->json([
            'message' => "Camp occupancy updated to {$newOcc} / {$camp->capacity}.",
            'camp' => $this->formatCamp($camp->fresh('organization')),
        ]);
    }

    /**
     * Submit a shelter expansion / capacity request to Main Admin.
     */
    public function requestCapacity(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);

        $validated = $request->validate([
            'requested_capacity' => ['required', 'integer', 'min:1', 'max:5000'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $disasterId = DisasterEvent::orderBy('id')->value('id');
        $requestNumber = 'REQ-CAP-' . now()->format('Y') . '-' . strtoupper(Str::random(5));

        $req = EmergencyRequest::create([
            'request_number' => $requestNumber,
            'disaster_event_id' => $disasterId,
            'request_type' => 'shelter_expansion',
            'description' => "Camp Capacity Expansion (+{$validated['requested_capacity']} beds) for {$camp->shelter_name}: {$validated['reason']}",
            'location_name' => $camp->area,
            'latitude' => $camp->latitude,
            'longitude' => $camp->longitude,
            'shelter_id' => $camp->shelter_id,
            'organization_id' => $camp->organization_id,
            'people_affected' => (int) $validated['requested_capacity'],
            'priority' => 'high',
            'status' => 'pending_approval',
            'source' => 'camp_admin',
            'requester_name' => $request->user()->name,
            'requester_phone' => $camp->contact_phone,
        ]);

        return response()->json([
            'message' => 'Additional capacity request submitted to Main Admin.',
            'request' => $req,
        ], 201);
    }

    /**
     * Camp-scoped volunteers, camp tasks, and active attendance state.
     */
    public function volunteers(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);
        $campId = $camp->shelter_id;
        $volunteerIds = $this->campVolunteerIds($campId);

        $activeByVol = VolunteerAttendance::where('shelter_id', $campId)
            ->whereIn('status', ['checked_in', 'on_duty'])
            ->get()
            ->keyBy('volunteer_id');

        $volunteers = Volunteer::with('organization')
            ->whereIn('volunteer_id', $volunteerIds ?: [0])
            ->orderBy('name')
            ->get()
            ->map(function ($v) use ($activeByVol) {
                $activeAtt = $activeByVol->get($v->volunteer_id);

                return [
                    'volunteer_id' => $v->volunteer_id,
                    'volunteer_code' => $v->volunteer_code ?? ('VOL-' . $v->volunteer_id),
                    'name' => $v->name,
                    'phone' => $v->phone,
                    'skills' => $v->skills,
                    'is_available' => (bool) $v->is_available,
                    'assignment_status' => $v->assignment_status,
                    'current_activity' => $v->current_activity,
                    'organization_name' => $v->organization?->name,
                    'active_attendance' => $activeAtt ? $this->verificationService->formatAttendance($activeAtt) : null,
                ];
            });

        $tasks = VolunteerTask::with('volunteer')
            ->where('shelter_id', $campId)
            ->orderByDesc('id')
            ->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'volunteer_id' => $t->volunteer_id,
                'volunteer_name' => $t->volunteer?->name,
                'title' => $t->title,
                'description' => $t->description,
                'category' => $t->category,
                'priority' => $t->priority,
                'status' => $t->status,
                'due_at' => $t->due_at?->toIso8601String(),
                'created_at' => $t->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'volunteers' => $volunteers,
            'tasks' => $tasks,
        ]);
    }

    /**
     * Inspect full profile, availability, live GPS, and assignment history for a camp-authorized volunteer.
     */
    public function showVolunteer(Request $request, int $id): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);

        /** @var Volunteer|null $volunteer */
        $volunteer = Volunteer::with([
            'user:id,email,is_active',
            'organization:id,name',
            'shelter:shelter_id,shelter_name,area,latitude,longitude',
            'assignments' => fn ($q) => $q->with(['emergencyRequest:id,request_number,emergency_type,location_name,priority,status', 'assignedByUser:id,name'])
                ->orderByDesc('id')
                ->limit(15),
        ])->find($id);

        if (! $volunteer) {
            return response()->json(['message' => 'Volunteer not found.'], 404);
        }

        if (! $this->verificationService->isVolunteerAuthorizedForCamp($volunteer, $camp)) {
            return response()->json([
                'message' => 'Volunteer is not assigned or authorized for your relief camp.',
            ], 403);
        }

        $activeAtt = VolunteerAttendance::where('volunteer_id', $volunteer->volunteer_id)
            ->where('shelter_id', $camp->shelter_id)
            ->whereIn('status', ['checked_in', 'on_duty'])
            ->latest('id')
            ->first();

        return response()->json([
            'camp' => $this->formatCamp($camp),
            'volunteer' => [
                'volunteer_id' => $volunteer->volunteer_id,
                'volunteer_code' => $volunteer->volunteer_code ?? ('VOL-' . $volunteer->volunteer_id),
                'name' => $volunteer->name,
                'email' => $volunteer->user?->email,
                'is_account_active' => $volunteer->user ? (bool) $volunteer->user->is_active : true,
                'phone' => $volunteer->phone,
                'skills' => $volunteer->skills,
                'experience_years' => (int) ($volunteer->experience_years ?? 0),
                'assigned_area' => $volunteer->assigned_area,
                'is_available' => (bool) $volunteer->is_available,
                'assignment_status' => $volunteer->assignment_status,
                'current_activity' => $volunteer->current_activity,
                'current_latitude' => $volunteer->current_latitude !== null ? (float) $volunteer->current_latitude : null,
                'current_longitude' => $volunteer->current_longitude !== null ? (float) $volunteer->current_longitude : null,
                'location_shared_at' => $volunteer->location_shared_at?->toIso8601String(),
                'organization' => $volunteer->organization ? [
                    'id' => $volunteer->organization->id,
                    'name' => $volunteer->organization->name,
                ] : null,
                'registered_camp' => $volunteer->shelter ? [
                    'shelter_id' => $volunteer->shelter->shelter_id,
                    'shelter_name' => $volunteer->shelter->shelter_name,
                    'area' => $volunteer->shelter->area,
                ] : null,
                'active_attendance' => $activeAtt ? $this->verificationService->formatAttendance($activeAtt) : null,
                'recent_assignments' => $this->formatAssignmentHistoryCollection($volunteer->assignments),
            ],
        ]);
    }

    /**
     * List emergency SOS assignment history strictly scoped to the Camp Admin's relief camp.
     */
    public function assignments(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);
        $campId = (int) $camp->shelter_id;

        /** @var \Illuminate\Database\Eloquent\Collection<int, VolunteerAssignment> $rows */
        $rows = VolunteerAssignment::with([
            'volunteer:volunteer_id,volunteer_code,name,phone,skills',
            'emergencyRequest:id,request_number,emergency_type,priority,location_name,status,shelter_id',
            'assignedByUser:id,name',
        ])
            ->where('assignment_type', 'emergency_request')
            ->where(function ($q) use ($campId) {
                $q->where('shelter_id', $campId)
                    ->orWhereHas('emergencyRequest', fn ($sq) => $sq->where('shelter_id', $campId));
            })
            ->orderByDesc('id')
            ->get();

        $formatted = $this->formatAssignmentHistoryCollection($rows->all());
        $active = array_values(array_filter(
            $formatted,
            fn (array $a): bool => in_array($a['status'], ['assigned', 'accepted', 'in_progress'], true)
        ));

        return response()->json([
            'camp' => $this->formatCamp($camp),
            'total_count' => count($formatted),
            'active_assignments' => $active,
            'assignment_history' => $formatted,
        ]);
    }

    /**
     * Assign a camp-level task strictly to a volunteer linked to this camp.
     */
    public function storeTask(Request $request, int $id): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);
        $allowedVolunteerIds = $this->campVolunteerIds($camp->shelter_id);

        if (!in_array($id, $allowedVolunteerIds, true)) {
            return response()->json([
                'message' => 'Volunteer is not assigned to your relief camp.',
            ], 403);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['nullable', 'string', 'max:80'],
            'priority' => ['nullable', 'in:low,medium,high,critical'],
        ]);

        $task = VolunteerTask::create([
            'shelter_id' => $camp->shelter_id,
            'volunteer_id' => $id,
            'assigned_by' => $request->user()->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'category' => $validated['category'] ?? 'Operations',
            'priority' => $validated['priority'] ?? 'medium',
            'status' => 'PENDING',
        ]);

        Volunteer::where('volunteer_id', $id)->update([
            'current_activity' => $validated['title'],
        ]);

        return response()->json([
            'message' => 'Camp task assigned to volunteer.',
            'task' => $task,
        ], 201);
    }

    /**
     * Verify a volunteer via Volunteer ID + hashed expiring single-use 6-digit PIN.
     */
    public function verifyIdentity(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);

        $validated = $request->validate([
            'method' => ['nullable', 'in:pin'],
            'volunteer_identifier' => ['required', 'string', 'max:120'],
            'pin' => ['required', 'digits:6'],
        ]);

        $identifier = trim((string) $validated['volunteer_identifier']);
        /** @var Volunteer|null $volunteer */
        $volunteer = Volunteer::with(['organization', 'shelter'])
            ->whereRaw('UPPER(volunteer_code) = ?', [strtoupper($identifier)])
            ->when(ctype_digit($identifier), fn ($q) => $q->orWhere('volunteer_id', (int) $identifier))
            ->first();

        if (!$volunteer instanceof Volunteer) {
            return response()->json(['message' => 'Invalid Volunteer ID or PIN.'], 422);
        }

        if (!$this->verificationService->isVolunteerAuthorizedForCamp($volunteer, $camp)) {
            return response()->json([
                'message' => 'Volunteer is not authorized or assigned to this relief camp.',
            ], 403);
        }

        if ($volunteer->pin_locked_until && $volunteer->pin_locked_until->isFuture()) {
            return response()->json([
                'message' => 'Verification temporarily locked due to too many invalid PIN attempts. Please try again later.',
            ], 429);
        }

        if (empty($volunteer->pin_hash) || !$volunteer->pin_expires_at || $volunteer->pin_expires_at->isPast()) {
            return response()->json([
                'message' => 'PIN is missing or expired. Ask the volunteer to regenerate a fresh PIN.',
            ], 422);
        }

        if (!Hash::check((string) $validated['pin'], (string) $volunteer->pin_hash)) {
            $attempts = (int) $volunteer->pin_attempts + 1;
            $updates = ['pin_attempts' => $attempts];
            if ($attempts >= VolunteerVerificationService::MAX_PIN_ATTEMPTS) {
                $updates['pin_locked_until'] = now()->addMinutes(VolunteerVerificationService::LOCK_MINUTES);
            }
            $volunteer->update($updates);

            $remaining = max(0, VolunteerVerificationService::MAX_PIN_ATTEMPTS - $attempts);

            return response()->json([
                'message' => $remaining > 0
                    ? "Invalid PIN. {$remaining} attempt(s) remaining before temporary lockout."
                    : 'Too many invalid PIN attempts. Verification locked for 15 minutes.',
            ], $remaining > 0 ? 422 : 429);
        }

        // Single-use consumption: invalidate PIN immediately upon verification
        $volunteer->update([
            'pin_hash' => null,
            'pin_expires_at' => null,
            'pin_attempts' => 0,
            'pin_locked_until' => null,
        ]);

        $activeAttendance = VolunteerAttendance::where('volunteer_id', $volunteer->volunteer_id)
            ->whereIn('status', ['checked_in', 'on_duty'])
            ->first();

        return response()->json([
            'message' => 'Volunteer identity verified successfully.',
            'volunteer' => [
                'volunteer_id' => $volunteer->volunteer_id,
                'volunteer_code' => $volunteer->volunteer_code ?? ('VOL-' . $volunteer->volunteer_id),
                'name' => $volunteer->name,
                'organization' => $volunteer->organization?->name ?? 'Unassigned',
                'assigned_camp' => $volunteer->shelter?->shelter_name ?? $camp->shelter_name,
                'assignment_status' => $volunteer->assignment_status,
                'is_available' => (bool) $volunteer->is_available,
            ],
            'verification_method' => 'pin',
            'active_attendance' => $activeAttendance ? $this->verificationService->formatAttendance($activeAttendance) : null,
        ]);
    }

    /**
     * Camp-scoped attendance history and currently checked-in volunteers.
     */
    public function attendanceIndex(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);

        $records = VolunteerAttendance::with(['volunteer.organization', 'shelter'])
            ->where('shelter_id', $camp->shelter_id)
            ->orderByDesc('check_in_at')
            ->orderByDesc('id')
            ->get()
            ->map(function ($a) {
                /** @var VolunteerAttendance $a */
                return $this->verificationService->formatAttendance($a);
            })
            ->values();

        $activeCheckIns = $records->filter(fn ($a) => in_array($a['status'], ['checked_in', 'on_duty'], true))->values();

        return response()->json([
            'active_check_ins' => $activeCheckIns,
            'on_duty_count' => $activeCheckIns->where('status', 'on_duty')->count(),
            'checked_in_count' => $activeCheckIns->where('status', 'checked_in')->count(),
            'latest_verified_scan' => $activeCheckIns->first(),
            'history' => $records,
        ]);
    }

    /**
     * Confirm volunteer check-in at this assigned camp (preventing duplicate active check-ins).
     */
    public function checkIn(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);

        $validated = $request->validate([
            'volunteer_id' => ['required', 'integer', 'exists:volunteers,volunteer_id'],
            'verification_method' => ['nullable', 'in:pin'],
            'start_duty' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $volunteer = Volunteer::findOrFail((int) $validated['volunteer_id']);
        if (!$this->verificationService->isVolunteerAuthorizedForCamp($volunteer, $camp)) {
            return response()->json(['message' => 'Volunteer is not authorized for this relief camp.'], 403);
        }

        $duplicateActive = VolunteerAttendance::where('volunteer_id', $volunteer->volunteer_id)
            ->whereIn('status', ['checked_in', 'on_duty'])
            ->exists();

        if ($duplicateActive) {
            return response()->json([
                'message' => 'Volunteer already has an active check-in session. Check out before starting a new check-in.',
            ], 409);
        }

        $startDuty = (bool) ($validated['start_duty'] ?? false);
        $now = now();
        $attendance = VolunteerAttendance::create([
            'volunteer_id' => $volunteer->volunteer_id,
            'shelter_id' => $camp->shelter_id,
            'verified_by_user_id' => $request->user()->id,
            'verification_method' => $validated['verification_method'] ?? 'pin',
            'status' => $startDuty ? 'on_duty' : 'checked_in',
            'check_in_at' => $now,
            'duty_started_at' => $startDuty ? $now : null,
            'notes' => $validated['notes'] ?? null,
        ]);

        return response()->json([
            'message' => $startDuty
                ? "Volunteer {$volunteer->name} checked in and started duty at {$camp->shelter_name}."
                : "Volunteer {$volunteer->name} checked into {$camp->shelter_name}.",
            'attendance' => $this->verificationService->formatAttendance($attendance),
        ], 201);
    }

    /**
     * Record duty start time separately from check-in time.
     */
    public function startDuty(Request $request, int $id): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);
        $attendance = VolunteerAttendance::find($id);

        if (!$attendance || (int) $attendance->shelter_id !== (int) $camp->shelter_id) {
            return response()->json(['message' => 'Attendance record not found for your camp.'], 404);
        }

        if ($attendance->status !== 'checked_in') {
            return response()->json(['message' => "Cannot start duty from '{$attendance->status}' state."], 422);
        }

        $updated = $this->verificationService->startDutyForAttendance($attendance);

        return response()->json([
            'message' => 'Volunteer duty start time recorded.',
            'attendance' => $this->verificationService->formatAttendance($updated),
        ]);
    }

    /**
     * Record check-out time and compute completed duty duration cleanly.
     */
    public function checkOut(Request $request, int $id): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);
        $attendance = VolunteerAttendance::find($id);

        if (!$attendance || (int) $attendance->shelter_id !== (int) $camp->shelter_id) {
            return response()->json(['message' => 'Attendance record not found for your camp.'], 404);
        }

        if (!in_array($attendance->status, ['checked_in', 'on_duty'], true)) {
            return response()->json(['message' => 'Volunteer is already checked out.'], 422);
        }

        $updated = $this->verificationService->checkOutAttendance($attendance);

        return response()->json([
            'message' => 'Volunteer checked out and duty duration calculated.',
            'attendance' => $this->verificationService->formatAttendance($updated),
        ]);
    }

    /**
     * Read-only camp resource stock and consumption movements for assigned camp ONLY.
     */
    public function resources(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);
        $campId = $camp->shelter_id;

        $inventories = CampInventory::with('resource')
            ->where('shelter_id', $campId)
            ->orderBy('quantity')
            ->get()
            ->map(function ($inv) {
                $availableQty = $inv instanceof CampInventory
                    ? $inv->availableQuantity()
                    : max(0, (int) $inv->quantity - (int) ($inv->reserved_quantity ?? 0));

                return [
                    'id' => $inv->id,
                    'resource_id' => $inv->resource_id,
                    'item_name' => $inv->resource?->item_name ?? ("Resource #{$inv->resource_id}"),
                    'category' => $inv->resource?->category ?? 'supplies',
                    'unit' => $inv->resource?->unit ?? 'units',
                    'quantity' => (int) $inv->quantity,
                    'reserved_quantity' => (int) ($inv->reserved_quantity ?? 0),
                    'available_quantity' => $availableQty,
                    'is_low_stock' => $availableQty <= self::LOW_STOCK_THRESHOLD,
                    'updated_at' => $inv->updated_at?->toIso8601String(),
                ];
            });

        $movements = CampInventoryMovement::with(['resource', 'user'])
            ->where('shelter_id', $campId)
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'item_name' => $m->resource?->item_name ?? ("Resource #{$m->resource_id}"),
                'movement_type' => $m->movement_type,
                'quantity' => (int) $m->quantity,
                'notes' => $m->notes,
                'recorded_by' => $m->user?->name ?? 'Camp Staff',
                'created_at' => $m->created_at?->toIso8601String(),
            ]);

        $availableCatalog = Resource::when(
            $camp->organization_id,
            fn ($q) => $q->where(fn ($sq) => $sq->where('organization_id', $camp->organization_id)->orWhereNull('organization_id'))
        )->orderBy('item_name')->get(['resource_id', 'item_name', 'category', 'unit', 'quantity_available']);

        return response()->json([
            'inventories' => $inventories,
            'movements' => $movements,
            'catalog' => $availableCatalog,
        ]);
    }

    /**
     * View supply requests submitted by this assigned camp ONLY.
     */
    public function supplyRequests(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);

        $requests = SupplyRequest::with(['items.resource', 'requester', 'reviewer'])
            ->where('shelter_id', $camp->shelter_id)
            ->orderByDesc('id')
            ->get()
            ->map(fn ($sr) => [
                'id' => $sr->id,
                'status' => $sr->status,
                'rejection_reason' => $sr->rejection_reason,
                'requested_by' => $sr->requester?->name,
                'reviewed_by' => $sr->reviewer?->name,
                'created_at' => $sr->created_at?->toIso8601String(),
                'items' => $sr->items->map(fn ($it) => [
                    'id' => $it->id,
                    'resource_id' => $it->resource_id,
                    'item_name' => $it->resource?->item_name ?? ("Resource #{$it->resource_id}"),
                    'category' => $it->resource?->category,
                    'unit' => $it->resource?->unit,
                    'requested_quantity' => (int) $it->requested_quantity,
                    'approved_quantity' => $it->approved_quantity !== null ? (int) $it->approved_quantity : null,
                    'urgency' => $it->urgency,
                    'reason' => $it->reason,
                ])->values(),
            ]);

        $catalog = Resource::when(
            $camp->organization_id,
            fn ($q) => $q->where(fn ($sq) => $sq->where('organization_id', $camp->organization_id)->orWhereNull('organization_id'))
        )->orderBy('item_name')->get(['resource_id', 'item_name', 'category', 'unit', 'quantity_available']);

        return response()->json([
            'supply_requests' => $requests,
            'catalog' => $catalog,
        ]);
    }

    /**
     * Submit a camp resource request (Camp Admin cannot self-approve).
     */
    public function storeSupplyRequest(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);

        $validated = $request->validate([
            'resource_id' => ['required', 'integer', 'exists:resources,resource_id'],
            'requested_quantity' => ['required', 'integer', 'min:1', 'max:50000'],
            'urgency' => ['required', 'in:low,medium,high,critical'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);

        $created = DB::transaction(function () use ($camp, $request, $validated) {
            $sr = SupplyRequest::create([
                'shelter_id' => $camp->shelter_id,
                'requested_by' => $request->user()->id,
                'reviewed_by' => null,
                'status' => 'PENDING_REVIEW',
            ]);

            SupplyRequestItem::create([
                'supply_request_id' => $sr->id,
                'resource_id' => (int) $validated['resource_id'],
                'requested_quantity' => (int) $validated['requested_quantity'],
                'approved_quantity' => null,
                'urgency' => $validated['urgency'],
                'reason' => $validated['reason'],
            ]);

            return $sr->fresh(['items.resource']);
        });

        return response()->json([
            'message' => 'Resource request submitted to Organization / Main Admin.',
            'supply_request' => $created,
        ], 201);
    }

    /**
     * Read-only SOS Monitoring scoped to requests relevant to the assigned camp area/org/proximity.
     */
    public function sosMonitoring(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);
        $severity = strtolower((string) $request->query('severity', ''));
        $status = strtolower((string) $request->query('status', ''));

        $relevant = $this->fetchRelevantSosCollection($camp, $status === 'cancelled');

        if ($severity !== '') {
            $relevant = $relevant->filter(fn ($r) => strtolower((string) $r['priority']) === $severity);
        }
        if ($status !== '') {
            $relevant = $relevant->filter(function ($r) use ($status) {
                $st = strtolower((string) $r['status']);
                if (in_array($status, ['resolved', 'completed'], true)) {
                    return in_array($st, ['resolved', 'fulfilled', 'completed'], true);
                }
                if ($status === 'pending') {
                    return in_array($st, ['pending', 'submitted', 'pending_approval'], true);
                }
                return $st === $status;
            });
        }

        $includeNotifications = $request->boolean('include_notifications');
        $campNotifications = $this->campNotificationsFor($request->user(), $camp, ! $includeNotifications);
        $unreadCount = $includeNotifications
            ? $campNotifications->whereNull('read_at')->count()
            : $campNotifications->count();

        $payload = [
            'camp' => $this->formatCamp($camp),
            'sos_requests' => $relevant->values(),
            'unread_notifications_count' => $unreadCount,
            'recommendations' => CampRecommendation::with('emergencyRequest')
                ->where('shelter_id', $camp->shelter_id)
                ->orderByDesc('id')
                ->get(),
        ];

        if ($includeNotifications) {
            $payload['notifications'] = $campNotifications->take(30)
                ->map(fn ($notification) => $this->notificationService->formatNotification($notification))
                ->values();
        }

        return response()->json($payload);
    }

    /**
     * Update the status of an SOS request belonging strictly to the authenticated Camp Admin's camp.
     */
    public function updateSosStatus(
        UpdateCampSosStatusRequest $request,
        int $id,
        EmergencyAlertService $alertService
    ): JsonResponse {
        $camp = $this->resolveAssignedCamp($request);
        $sos = EmergencyRequest::with(['disasterEvent', 'shelter'])->find($id);

        if (! $sos) {
            return response()->json(['message' => 'SOS request not found.'], 404);
        }

        if ((int) $sos->shelter_id !== (int) $camp->shelter_id || in_array($sos->request_type, ['shelter_expansion', 'new_shelter_request'], true)) {
            return response()->json([
                'message' => 'This SOS request does not belong to your assigned relief camp.',
            ], 403);
        }

        $validated = $request->validated();
        $targetStatus = strtolower(trim((string) $validated['status']));
        $note = isset($validated['note']) && trim((string) $validated['note']) !== ''
            ? trim((string) $validated['note'])
            : null;

        try {
            $updated = $targetStatus === 'cancelled'
                ? $alertService->cancelAlert($sos, (int) $request->user()->id, $note ?? "Cancelled by Camp Admin ({$camp->shelter_name}).")
                : $alertService->transitionStatus($sos, $targetStatus, (int) $request->user()->id, $note ?? "Status updated to {$targetStatus} by Camp Admin ({$camp->shelter_name}).");
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $updated->load(['disasterEvent', 'shelter', 'statusHistories', 'assignedVolunteer', 'assignments.volunteer', 'assignments.assignedByUser']);

        return response()->json([
            'message' => 'SOS request status updated.',
            'sos_request' => $this->formatCampSos($updated, $camp),
        ]);
    }

    /**
     * Identify eligible nearby volunteers for an SOS request belonging strictly to this camp.
     */
    public function nearbyVolunteersForSos(
        NearbyVolunteersRequest $request,
        int $id,
        NearbyVolunteerService $nearbyService
    ): JsonResponse {
        $camp = $this->resolveAssignedCamp($request);
        $sos = EmergencyRequest::with('shelter')->find($id);

        if (! $sos) {
            return response()->json(['message' => 'SOS request not found.'], 404);
        }

        if ((int) $sos->shelter_id !== (int) $camp->shelter_id || in_array($sos->request_type, ['shelter_expansion', 'new_shelter_request'], true)) {
            return response()->json([
                'message' => 'This SOS request does not belong to your assigned relief camp.',
            ], 403);
        }

        try {
            $result = $nearbyService->findNearbyForSos($sos, $request->user(), $request->nearbyOptions());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'camp' => $this->formatCamp($camp),
            'sos_request' => $this->formatCampSos($sos, $camp),
            'target' => $result['target'],
            'criteria' => $result['criteria'],
            'resource_collection' => $result['resource_collection'],
            'recommended_volunteer' => $result['recommended_volunteer'],
            'volunteers' => $result['volunteers'],
        ]);
    }

    /**
     * Camp Admin approves and assigns a camp-authorized available volunteer to an SOS request.
     */
    public function assignVolunteerToSos(
        AssignCampVolunteerRequest $request,
        int $id,
        VolunteerDispatchService $dispatchService
    ): JsonResponse {
        $camp = $this->resolveAssignedCamp($request);
        $sos = EmergencyRequest::with(['disasterEvent', 'shelter', 'statusHistories'])->find($id);

        if (! $sos) {
            return response()->json(['message' => 'SOS request not found.'], 404);
        }

        if ((int) $sos->shelter_id !== (int) $camp->shelter_id || in_array($sos->request_type, ['shelter_expansion', 'new_shelter_request'], true)) {
            return response()->json([
                'message' => 'This SOS request does not belong to your assigned relief camp.',
            ], 403);
        }

        $validated = $request->validated();
        $volunteer = Volunteer::with('user')->find((int) $validated['volunteer_id']);
        if (! $volunteer) {
            return response()->json(['message' => 'Volunteer not found.'], 404);
        }

        if (! $this->verificationService->isVolunteerAuthorizedForCamp($volunteer, $camp)) {
            return response()->json([
                'message' => 'Volunteer is not assigned or authorized for your relief camp.',
            ], 403);
        }

        if ($volunteer->user && $volunteer->user->is_active === false) {
            return response()->json([
                'message' => 'Selected volunteer is currently unavailable.',
            ], 422);
        }

        $activeVolStatus = strtolower(trim((string) ($volunteer->assignment_status ?? 'available')));
        $hasActiveRescue = in_array($activeVolStatus, ['assigned', 'accepted', 'in_progress'], true)
            || VolunteerAssignment::where('volunteer_id', $volunteer->volunteer_id)
                ->where('assignment_type', 'emergency_request')
                ->whereIn('status', ['assigned', 'accepted', 'in_progress'])
                ->exists();

        if (! $hasActiveRescue && (! (bool) $volunteer->is_available || in_array($activeVolStatus, ['offline', 'unavailable'], true))) {
            return response()->json([
                'message' => 'Selected volunteer is currently unavailable.',
            ], 422);
        }

        try {
            $assignment = $dispatchService->assignVolunteerToEmergency(
                $volunteer,
                $sos,
                $request->user(),
                isset($validated['notes']) && trim((string) $validated['notes']) !== ''
                    ? trim((string) $validated['notes'])
                    : "Approved and dispatched by Camp Admin ({$camp->shelter_name}).",
                $camp,
                $validated['assistance_category'] ?? null
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        $freshSos = $sos->fresh([
            'disasterEvent',
            'shelter',
            'assignedVolunteer',
            'statusHistories',
            'assignments.volunteer',
            'assignments.assignedByUser',
        ]);

        return response()->json([
            'message' => "Volunteer {$volunteer->name} approved and notified for {$freshSos->request_number}.",
            'assignment' => $this->formatAssignmentHistoryRow($assignment),
            'sos_request' => $this->formatCampSos($freshSos, $camp),
        ], 201);
    }

    /**
     * Retrieve persistent emergency SOS notifications for the authenticated Camp Admin.
     */
    public function notifications(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);
        $user = $request->user();
        $unreadOnly = $request->boolean('unread_only');

        $allCampNotifications = $this->campNotificationsFor($user, $camp, false);
        $unreadCount = $allCampNotifications->whereNull('read_at')->count();
        $filtered = $unreadOnly ? $allCampNotifications->whereNull('read_at')->values() : $allCampNotifications;

        $items = $filtered->take(30)
            ->map(fn ($notification) => $this->notificationService->formatNotification($notification))
            ->values();

        return response()->json([
            'camp' => $this->formatCamp($camp),
            'unread_count' => $unreadCount,
            'notifications' => $items,
        ]);
    }

    /**
     * Mark a single Camp Admin notification as read (enforcing ownership and active camp scope).
     */
    public function markNotificationRead(Request $request, string $notificationId): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);
        $user = $request->user();

        $notification = $user->notifications()->where('id', $notificationId)->first();
        if (! $notification) {
            return response()->json(['message' => 'Notification not found.'], 404);
        }

        if ((int) ($notification->data['shelter_id'] ?? 0) !== (int) $camp->shelter_id) {
            return response()->json(['message' => 'This notification belongs to a different relief camp.'], 403);
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        return response()->json([
            'message' => 'Notification marked as read.',
            'notification' => $this->notificationService->formatNotification($notification->fresh()),
            'unread_count' => $this->campNotificationsFor($user, $camp, true)->count(),
        ]);
    }

    /**
     * Mark all unread notifications for the authenticated Camp Admin's current camp as read.
     */
    public function markAllNotificationsRead(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);
        $user = $request->user();
        $ids = $this->campNotificationsFor($user, $camp, true)->pluck('id')->all();

        if ($ids !== []) {
            $user->unreadNotifications()->whereIn('id', $ids)->update(['read_at' => now()]);
        }

        return response()->json([
            'message' => 'All camp notifications marked as read.',
            'unread_count' => 0,
        ]);
    }

    /**
     * Camp-scoped interactive map data (actual coordinates only; never fabricates coordinates).
     */
    public function mapData(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);
        $relevantSos = $this->fetchRelevantSosCollection($camp, false, false)
            ->filter(fn ($r) => $this->hasValidCoords($r['latitude'], $r['longitude']))
            ->values();

        // Other authorized open camps/shelters (same organization or nearby public open status only)
        $otherCamps = Shelter::where('shelter_id', '!=', $camp->shelter_id)
            ->where(function ($q) use ($camp) {
                if ($camp->organization_id) {
                    $q->where('organization_id', $camp->organization_id);
                }
                $q->orWhere('status', 'OPEN');
            })
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get()
            ->map(fn ($s) => [
                'shelter_id' => $s->shelter_id,
                'simulation_code' => $s->simulation_code,
                'is_simulation' => (bool) ($s->is_simulation ?? false),
                'shelter_name' => $s->shelter_name,
                'camp_type' => $s->camp_type ?? 'shelter',
                'area' => $s->area,
                'latitude' => (float) $s->latitude,
                'longitude' => (float) $s->longitude,
                'capacity' => (int) $s->capacity,
                'current_occupancy' => (int) $s->current_occupancy,
                'available_capacity' => max(0, (int) $s->capacity - (int) $s->current_occupancy),
                'status' => $s->status,
            ])->values();

        // ONLY camp-assigned volunteers who voluntarily shared GPS location
        $campId = (int) $camp->shelter_id;
        $volunteers = Volunteer::whereNotNull('location_shared_at')
            ->whereNotNull('current_latitude')
            ->whereNotNull('current_longitude')
            ->where(function ($q) use ($campId) {
                $q->where('shelter_id', $campId)
                    ->orWhereIn('volunteer_id', function ($sub) use ($campId) {
                        $sub->select('volunteer_id')
                            ->from('volunteer_assignments')
                            ->where('shelter_id', $campId)
                            ->where('assignment_type', 'relief_camp')
                            ->whereIn('status', ['assigned', 'accepted', 'in_progress']);
                    });
            })
            ->get()
            ->map(fn ($v) => [
                'volunteer_id' => $v->volunteer_id,
                'volunteer_code' => $v->volunteer_code ?? ('VOL-' . $v->volunteer_id),
                'is_simulation' => (bool) ($v->is_simulation ?? false),
                'name' => $v->name,
                'assignment_status' => $v->assignment_status,
                'latitude' => (float) $v->current_latitude,
                'longitude' => (float) $v->current_longitude,
                'location_shared_at' => $v->location_shared_at?->toIso8601String(),
            ])->values();

        return response()->json([
            'assigned_camp' => $this->formatCamp($camp),
            'sos_requests' => $relevantSos,
            'nearby_camps' => $otherCamps,
            'volunteers' => $volunteers,
            'recommendations' => CampRecommendation::where('shelter_id', $camp->shelter_id)
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    /**
     * Camp-scoped Bengaluru Eastern Corridor simulation view and scenario checks.
     */
    public function bengaluruSimulation(Request $request, SimulationScenarioService $simulationService): JsonResponse
    {
        return response()->json($simulationService->buildSimulationSnapshot($request->user()));
    }

    /**
     * Camp Admin recommends their assigned camp for a relevant SOS request (sent to Main Admin).
     */
    public function recommendSos(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);

        $validated = $request->validate([
            'emergency_request_id' => ['required', 'integer', 'exists:emergency_requests,id'],
            'recommendation_note' => ['required', 'string', 'min:4', 'max:500'],
        ]);

        $relevantIds = $this->fetchRelevantSosCollection($camp)->pluck('id')->all();
        $reqId = (int) $validated['emergency_request_id'];

        if (!in_array($reqId, $relevantIds, true)) {
            return response()->json([
                'message' => 'This SOS request is outside your assigned camp coordination scope.',
            ], 403);
        }

        $sos = EmergencyRequest::findOrFail($reqId);
        $sosStatus = strtolower(trim((string) $sos->status));
        if (in_array($sosStatus, ['resolved', 'fulfilled', 'completed', 'rejected', 'cancelled'], true)) {
            return response()->json([
                'message' => "Cannot recommend a camp for a {$sosStatus} SOS request.",
            ], 422);
        }
        $distanceKm = null;
        if ($this->hasValidCoords($camp->latitude, $camp->longitude) && $this->hasValidCoords($sos->latitude, $sos->longitude)) {
            $distanceKm = GeoDistance::haversineKm(
                (float) $camp->latitude,
                (float) $camp->longitude,
                (float) $sos->latitude,
                (float) $sos->longitude
            );
        }

        $available = max(0, (int) $camp->capacity - (int) $camp->current_occupancy);
        $rec = CampRecommendation::create([
            'shelter_id' => $camp->shelter_id,
            'emergency_request_id' => $sos->id,
            'recommended_by_user_id' => $request->user()->id,
            'recommendation_note' => $validated['recommendation_note'],
            'recommended_capacity_available' => $available,
            'distance_km' => $distanceKm,
            'status' => 'pending_admin_review',
        ]);

        return response()->json([
            'message' => 'Camp assistance recommendation sent to Main Admin.',
            'recommendation' => $rec,
        ], 201);
    }

    /**
     * Recent activities strictly scoped to this camp.
     */
    public function activities(Request $request): JsonResponse
    {
        $camp = $this->resolveAssignedCamp($request);

        return response()->json([
            'activities' => $this->buildCampActivityFeed($camp),
        ]);
    }

    private function campVolunteerIds(int $shelterId): array
    {
        $direct = Volunteer::where('shelter_id', $shelterId)->pluck('volunteer_id')->all();
        $assigned = VolunteerAssignment::where('shelter_id', $shelterId)
            ->where('assignment_type', 'relief_camp')
            ->whereIn('status', ['assigned', 'accepted', 'in_progress'])
            ->pluck('volunteer_id')
            ->all();

        return array_values(array_unique(array_merge($direct, $assigned)));
    }

    private function fetchRelevantSosCollection(Shelter $camp, bool $includeCancelled = false, bool $withHistories = true)
    {
        $relations = $withHistories
            ? ['disasterEvent', 'assignedVolunteer', 'statusHistories', 'assignments.volunteer', 'assignments.assignedByUser']
            : ['disasterEvent', 'assignedVolunteer', 'assignments.volunteer'];

        $rows = EmergencyRequest::with($relations)
            ->where('shelter_id', (int) $camp->shelter_id)
            ->whereNotIn('request_type', ['shelter_expansion', 'new_shelter_request'])
            ->orderByDesc('id')
            ->get();

        $items = [];
        foreach ($rows as $r) {
            /** @var EmergencyRequest $r */
            if (stripos((string) $r->request_type, 'Shelter') !== false && (string) $r->status === 'pending_approval') {
                continue;
            }
            if (! $includeCancelled && strtolower((string) $r->status) === 'cancelled') {
                continue;
            }
            $r->setRelation('shelter', $camp);
            $items[] = $this->formatCampSos($r, $camp);
        }

        return collect($items);
    }

    private function formatCampSos(EmergencyRequest $r, Shelter $camp): array
    {
        $campLat = $this->hasValidCoords($camp->latitude, $camp->longitude) ? (float) $camp->latitude : null;
        $campLng = $campLat !== null ? (float) $camp->longitude : null;
        $distanceKm = $r->camp_distance_km !== null ? (float) $r->camp_distance_km : null;

        if ($distanceKm === null && $campLat !== null && $this->hasValidCoords($r->latitude, $r->longitude)) {
            $distanceKm = GeoDistance::haversineKm(
                $campLat,
                $campLng,
                (float) $r->latitude,
                (float) $r->longitude
            );
        }

        $normalizedStatus = strtolower((string) $r->status);
        $isTerminal = in_array($normalizedStatus, ['resolved', 'fulfilled', 'completed', 'rejected', 'cancelled'], true);
        $isResolved = in_array($normalizedStatus, ['resolved', 'fulfilled', 'completed'], true);

        $activeAssignments = $r->relationLoaded('assignments')
            ? $r->assignments
                ->where('assignment_type', 'emergency_request')
                ->whereIn('status', ['assigned', 'accepted', 'in_progress'])
                ->values()
            : collect();

        $hasAnyEmergencyAssignment = $r->relationLoaded('assignments')
            && $r->assignments->where('assignment_type', 'emergency_request')->isNotEmpty();

        $showLegacyAssignedVolunteer = ! $isTerminal
            && $r->relationLoaded('assignedVolunteer')
            && $r->assignedVolunteer
            && ($activeAssignments->isNotEmpty() || ! $hasAnyEmergencyAssignment);

        $associatedShelter = $r->shelter ?? $camp;

        return [
            'id' => $r->id,
            'tracking_code' => $r->request_number,
            'request_number' => $r->request_number,
            'requester_name' => $r->requester_name,
            'requester_phone' => $r->requester_phone,
            'emergency_type' => $r->emergency_type ?? $r->request_type ?? 'SOS',
            'disaster_type' => $r->disasterEvent?->type ?? $r->emergency_type ?? $r->request_type,
            'request_type' => $r->request_type,
            'description' => $r->description,
            'latitude' => $r->latitude !== null ? (float) $r->latitude : null,
            'longitude' => $r->longitude !== null ? (float) $r->longitude : null,
            'location_name' => $r->location_name,
            'required_resources' => $r->required_resources ?? [],
            'associated_camp' => [
                'shelter_id' => $associatedShelter->shelter_id,
                'shelter_name' => $associatedShelter->shelter_name,
                'area' => $associatedShelter->area,
                'status' => $associatedShelter->status,
                'distance_km' => $distanceKm,
            ],
            'distance_km' => $distanceKm,
            'priority' => $r->priority,
            'severity' => $r->priority,
            'people_affected' => (int) ($r->people_affected ?? 1),
            'status' => $r->status,
            'is_terminal' => $isTerminal,
            'is_resolved' => $isResolved,
            'allowed_next_statuses' => EmergencyAlertService::ALLOWED_TRANSITIONS[$normalizedStatus] ?? [],
            'source' => $r->source ?? 'web',
            'shelter_id' => $r->shelter_id,
            'simulation_code' => $r->simulation_code,
            'is_simulation' => (bool) ($r->is_simulation ?? false),
            'submitted_at' => ($r->received_at ?? $r->created_at)?->toIso8601String(),
            'created_at' => $r->created_at?->toIso8601String(),
            'updated_at' => $r->updated_at?->toIso8601String(),
            'cancelled_at' => $r->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $r->cancellation_reason,
            'assigned_volunteer_id' => $isTerminal ? null : $r->assigned_volunteer_id,
            'assigned_volunteer' => $showLegacyAssignedVolunteer ? [
                'volunteer_id' => $r->assignedVolunteer->volunteer_id,
                'volunteer_code' => $r->assignedVolunteer->volunteer_code ?? ('VOL-' . $r->assignedVolunteer->volunteer_id),
                'name' => $r->assignedVolunteer->name,
                'phone' => $r->assignedVolunteer->phone,
                'skills' => $r->assignedVolunteer->skills,
            ] : null,
            'assigned_volunteers' => ! $isTerminal
                ? $activeAssignments->map(fn ($a) => [
                    'assignment_id' => $a->id,
                    'volunteer_id' => $a->volunteer_id,
                    'volunteer_code' => $a->volunteer?->volunteer_code ?? ('VOL-' . $a->volunteer_id),
                    'name' => $a->volunteer?->name,
                    'phone' => $a->volunteer?->phone,
                    'skills' => $a->volunteer?->skills,
                    'assistance_category' => $a->assistance_category,
                    'status' => $a->status,
                ])->values()->all()
                : [],
            'assistance_fulfillment' => app(VolunteerDispatchService::class)->computeAssistanceFulfillment($r),
            'assignment_history' => $r->relationLoaded('assignments')
                ? $this->formatAssignmentHistoryCollection(
                    $r->assignments->where('assignment_type', 'emergency_request')->sortByDesc('id')
                )
                : [],
            'status_histories' => $r->relationLoaded('statusHistories')
                ? $r->statusHistories->map(fn ($h) => [
                    'from_status' => $h->from_status,
                    'to_status' => $h->to_status,
                    'note' => $h->note,
                    'changed_at' => $h->changed_at?->toIso8601String(),
                ])->values()->all()
                : [],
        ];
    }

    private function buildCampActivityFeed(Shelter $camp, int $perSourceLimit = 15): array
    {
        $campId = $camp->shelter_id;
        $items = [];

        foreach (VolunteerAttendance::with('volunteer')->where('shelter_id', $campId)->orderByDesc('id')->limit($perSourceLimit)->get() as $att) {
            $items[] = [
                'id' => 'att-' . $att->id,
                'category' => 'attendance',
                'summary' => "{$att->volunteer?->name}: status {$att->status} via {$att->verification_method}.",
                'timestamp' => ($att->check_out_at ?? $att->duty_started_at ?? $att->check_in_at)?->toIso8601String(),
            ];
        }

        foreach (VolunteerTask::with('volunteer')->where('shelter_id', $campId)->orderByDesc('id')->limit($perSourceLimit)->get() as $t) {
            $items[] = [
                'id' => 'task-' . $t->id,
                'category' => 'volunteer_task',
                'summary' => "Task '{$t->title}' assigned to {$t->volunteer?->name} ({$t->status}).",
                'timestamp' => ($t->updated_at ?? $t->created_at)?->toIso8601String(),
            ];
        }

        $secondaryLimit = min(10, $perSourceLimit);

        foreach (SupplyRequest::with('items.resource')->where('shelter_id', $campId)->orderByDesc('id')->limit($secondaryLimit)->get() as $sr) {
            $firstItem = $sr->items->first();
            $label = $firstItem ? "{$firstItem->requested_quantity}x {$firstItem->resource?->item_name}" : "Request #{$sr->id}";
            $items[] = [
                'id' => 'sr-' . $sr->id,
                'category' => 'supply_request',
                'summary' => "Supply request ({$label}) status: {$sr->status}.",
                'timestamp' => ($sr->updated_at ?? $sr->created_at)?->toIso8601String(),
            ];
        }

        foreach (CampInventoryMovement::with('resource')->where('shelter_id', $campId)->orderByDesc('id')->limit($secondaryLimit)->get() as $m) {
            $items[] = [
                'id' => 'mov-' . $m->id,
                'category' => 'inventory',
                'summary' => "Stock {$m->movement_type}: {$m->quantity}x {$m->resource?->item_name}.",
                'timestamp' => $m->created_at?->toIso8601String(),
            ];
        }

        foreach (CampRecommendation::with('emergencyRequest')->where('shelter_id', $campId)->orderByDesc('id')->limit($secondaryLimit)->get() as $rec) {
            $items[] = [
                'id' => 'rec-' . $rec->id,
                'category' => 'recommendation',
                'summary' => "Recommended camp for {$rec->emergencyRequest?->request_number} ({$rec->status}).",
                'timestamp' => $rec->created_at?->toIso8601String(),
            ];
        }

        foreach (VolunteerAssignment::with(['volunteer', 'emergencyRequest'])
            ->where('assignment_type', 'emergency_request')
            ->where('shelter_id', $campId)
            ->orderByDesc('id')
            ->limit($secondaryLimit)
            ->get() as $assign) {
            $items[] = [
                'id' => 'sos-assign-' . $assign->id,
                'category' => 'sos_assignment',
                'summary' => "SOS {$assign->emergencyRequest?->request_number}: {$assign->volunteer?->name} ({$assign->status}).",
                'timestamp' => ($assign->completed_at ?? $assign->responded_at ?? $assign->assigned_at ?? $assign->created_at)?->toIso8601String(),
            ];
        }

        usort($items, function ($a, $b) {
            $ta = $a['timestamp'] ? Carbon::parse($a['timestamp'])->getTimestamp() : 0;
            $tb = $b['timestamp'] ? Carbon::parse($b['timestamp'])->getTimestamp() : 0;

            return $tb <=> $ta;
        });

        return array_slice($items, 0, 50);
    }

    private function formatAssignmentHistoryRow(VolunteerAssignment $a): array
    {
        return [
            'id' => $a->id,
            'volunteer_id' => $a->volunteer_id,
            'volunteer_code' => $a->volunteer?->volunteer_code ?? ('VOL-' . $a->volunteer_id),
            'volunteer_name' => $a->volunteer?->name,
            'volunteer_phone' => $a->volunteer?->phone,
            'emergency_request_id' => $a->emergency_request_id,
            'tracking_code' => $a->emergencyRequest?->request_number,
            'emergency_type' => $a->emergencyRequest?->emergency_type,
            'location_name' => $a->emergencyRequest?->location_name,
            'shelter_id' => $a->shelter_id,
            'assignment_type' => $a->assignment_type,
            'assistance_category' => $a->assistance_category,
            'status' => $a->status,
            'notes' => $a->notes,
            'rejection_reason' => $a->rejection_reason,
            'assigned_by' => $a->assigned_by,
            'assigned_by_name' => $a->assignedByUser?->name,
            'assigned_at' => $a->assigned_at?->toIso8601String(),
            'responded_at' => $a->responded_at?->toIso8601String(),
            'completed_at' => $a->completed_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function formatAssignmentHistoryCollection(iterable $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            if ($row instanceof VolunteerAssignment) {
                $items[] = $this->formatAssignmentHistoryRow($row);
            }
        }

        return $items;
    }

    private function formatCamp(Shelter $camp): array
    {
        $cap = max(1, (int) $camp->capacity);
        $occ = (int) $camp->current_occupancy;

        return [
            'shelter_id' => $camp->shelter_id,
            'shelter_name' => $camp->shelter_name,
            'simulation_code' => $camp->simulation_code,
            'is_simulation' => (bool) ($camp->is_simulation ?? false),
            'camp_type' => $camp->camp_type ?? 'shelter',
            'area' => $camp->area,
            'address' => $camp->address,
            'latitude' => $camp->latitude !== null ? (float) $camp->latitude : null,
            'longitude' => $camp->longitude !== null ? (float) $camp->longitude : null,
            'capacity' => (int) $camp->capacity,
            'current_occupancy' => $occ,
            'available_capacity' => max(0, (int) $camp->capacity - $occ),
            'occupancy_percent' => min(100, (int) round(($occ / $cap) * 100)),
            'status' => $camp->status,
            'has_food' => (bool) ($camp->has_food ?? true),
            'has_water' => (bool) ($camp->has_water ?? true),
            'has_medical' => (bool) ($camp->has_medical ?? false),
            'contact_person' => $camp->contact_person,
            'contact_phone' => $camp->contact_phone,
            'organization_id' => $camp->organization_id,
            'organization_name' => $camp->organization?->name,
        ];
    }

    private function campNotificationsFor(User $user, Shelter $camp, bool $unreadOnly = false)
    {
        $query = $unreadOnly ? $user->unreadNotifications() : $user->notifications();

        return $query->orderByDesc('created_at')
            ->get()
            ->filter(fn ($notification) => (int) ($notification->data['shelter_id'] ?? 0) === (int) $camp->shelter_id)
            ->values();
    }

    private function hasValidCoords(mixed $lat, mixed $lng): bool
    {
        return $lat !== null && $lng !== null && is_numeric($lat) && is_numeric($lng)
            && (float) $lat >= -90 && (float) $lat <= 90
            && (float) $lng >= -180 && (float) $lng <= 180;
    }
}
