<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\StoreAdminCampRequest;
use App\Http\Requests\Admin\StoreOrganizationRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateAdminCampRequest;
use App\Http\Requests\Management\NearbyVolunteersRequest;
use App\Models\AdminActivityLog;
use App\Models\DisasterEvent;
use App\Models\Distribution;
use App\Models\EmergencyRequest;
use App\Models\EmergencyRequestStatusHistory;
use App\Models\Organization;
use App\Models\ReliefRequest;
use App\Models\Resource;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerActivityReport;
use App\Models\VolunteerAssignment;
use App\Services\EmergencyAlertService;
use App\Services\NearbyVolunteerService;
use App\Services\SimulationScenarioService;
use App\Services\VolunteerDispatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AdminController extends Controller
{
    private const TERMINAL_SOS_STATUSES = ['resolved', 'fulfilled', 'rejected', 'cancelled'];
    private const ACTIVE_RESCUE_STATUSES = ['assigned', 'accepted', 'in_progress'];
    private const LOW_STOCK_THRESHOLD = 50;

    public function __construct(
        private readonly EmergencyAlertService $alertService,
        private readonly VolunteerDispatchService $dispatchService,
    ) {
    }

    /**
     * System-wide overview metrics, charts, and recent activity feed.
     */
    public function overview(): JsonResponse
    {
        $requestSummaryRows = EmergencyRequest::select(['status', 'priority'])->get();
        $pendingSosCount = $requestSummaryRows->filter(
            fn ($r) => in_array(strtolower((string) $r->status), ['pending', 'submitted', 'pending_approval'], true)
        )->count();

        $activeAssignmentsCount = VolunteerAssignment::where('assignment_type', 'emergency_request')
            ->whereIn('status', self::ACTIVE_RESCUE_STATUSES)
            ->count();

        $activeRequestOps = $requestSummaryRows->filter(
            fn ($r) => in_array(strtolower((string) $r->status), ['assigned', 'accepted', 'in_progress', 'approved'], true)
        )->count();

        $resourceStats = Resource::selectRaw(
            'COALESCE(SUM(quantity_available), 0) as total_units, SUM(CASE WHEN quantity_available <= ? THEN 1 ELSE 0 END) as low_stock',
            [self::LOW_STOCK_THRESHOLD]
        )->first();
        $totalResourceUnits = (int) ($resourceStats?->total_units ?? 0);
        $lowStockCount = (int) ($resourceStats?->low_stock ?? 0);

        $sosByStatus = $requestSummaryRows
            ->groupBy('status')
            ->map(function ($group, $status) {
                $statusVal = $group->first()?->status ?? $status;
                return [
                    'label' => ucfirst(str_replace('_', ' ', (string) $statusVal)),
                    'status' => $statusVal,
                    'count' => $group->count(),
                ];
            })
            ->values();

        $sosByPriority = $requestSummaryRows
            ->groupBy('priority')
            ->map(function ($group, $priority) {
                $priorityVal = $group->first()?->priority ?? $priority;
                return [
                    'label' => ucfirst((string) $priorityVal),
                    'priority' => $priorityVal,
                    'count' => $group->count(),
                ];
            })
            ->values();

        $disasterRows = DisasterEvent::select(['type', 'status'])->get();
        $disastersByType = $disasterRows
            ->groupBy('type')
            ->map(function ($group, $type) {
                $typeVal = $group->first()?->type ?? $type;
                return [
                    'label' => ucfirst((string) $typeVal),
                    'type' => $typeVal,
                    'count' => $group->count(),
                ];
            })
            ->values();

        $orgStats = Organization::selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active")->first();
        $volStats = Volunteer::selectRaw('COUNT(*) as total, SUM(CASE WHEN is_available = 1 THEN 1 ELSE 0 END) as available')->first();
        $campStats = Shelter::selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'OPEN' THEN 1 ELSE 0 END) as open_count")->first();

        return response()->json([
            'metrics' => [
                'total_organizations' => (int) ($orgStats?->total ?? 0),
                'active_organizations' => (int) ($orgStats?->active ?? 0),
                'total_volunteers' => (int) ($volStats?->total ?? 0),
                'available_volunteers' => (int) ($volStats?->available ?? 0),
                'total_camps' => (int) ($campStats?->total ?? 0),
                'open_camps' => (int) ($campStats?->open_count ?? 0),
                'total_sos_requests' => $requestSummaryRows->count(),
                'pending_sos_requests' => $pendingSosCount,
                'active_rescue_operations' => max($activeAssignmentsCount, $activeRequestOps),
                'active_disaster_events' => $disasterRows->where('status', 'active')->count(),
                'total_disaster_events' => $disasterRows->count(),
                'total_resource_units' => $totalResourceUnits,
                'low_stock_resources' => $lowStockCount,
                'total_distributions' => Distribution::count(),
                'total_users' => User::count(),
            ],
            'charts' => [
                'sos_by_status' => $sosByStatus,
                'sos_by_priority' => $sosByPriority,
                'disasters_by_type' => $disastersByType,
            ],
            'recent_activities' => array_slice($this->buildUnifiedActivityFeed(10), 0, 10),
        ]);
    }

    /**
     * List all registered organizations with operational summary counts.
     */
    public function organizations(Request $request): JsonResponse
    {
        $query = Organization::withCount(['shelters', 'resources', 'volunteers'])
            ->orderBy('name');

        if ($request->filled('status')) {
            $query->where('status', strtolower((string) $request->query('status')));
        }
        if ($request->filled('type')) {
            $query->where('type', strtolower((string) $request->query('type')));
        }
        if ($request->filled('search')) {
            $s = '%' . trim((string) $request->query('search')) . '%';
            $query->where(fn ($q) => $q->where('name', 'like', $s)->orWhere('area', 'like', $s)->orWhere('email', 'like', $s));
        }

        $orgs = $query->get()->map(fn (Organization $org) => $this->formatOrganizationSummary($org));

        return response()->json(['organizations' => $orgs]);
    }

    /**
     * Create a new relief organization (and optionally its initial coordinator account).
     */
    public function storeOrganization(StoreOrganizationRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $createCoordinator = (bool) ($validated['create_coordinator'] ?? false);

        $result = DB::transaction(function () use ($validated, $createCoordinator) {
            $org = Organization::create([
                'name' => $validated['name'],
                'type' => $validated['type'],
                'registration_number' => $validated['registration_number'],
                'email' => $validated['email'],
                'phone' => $validated['phone'],
                'area' => $validated['area'],
                'status' => $validated['status'] ?? 'active',
                'description' => filled($validated['description'] ?? null) ? $validated['description'] : null,
            ]);

            $coordinator = null;
            if ($createCoordinator) {
                $coordinator = User::create([
                    'name' => trim((string) $validated['coordinator_name']),
                    'email' => $validated['coordinator_email'],
                    'password' => $validated['coordinator_password'],
                    'role' => 'organization',
                    'is_active' => true,
                    'organization_id' => $org->id,
                    'shelter_id' => null,
                ])->fresh(['organization', 'shelter', 'volunteer']);
            }

            return compact('org', 'coordinator');
        });

        /** @var Organization $org */
        $org = $result['org'];
        /** @var User|null $coordinator */
        $coordinator = $result['coordinator'];

        $this->logAdminAction(
            $request,
            'organization_created',
            'organization',
            $org->id,
            "Created organization '{$org->name}' ({$org->registration_number}).",
            [
                'type' => $org->type,
                'status' => $org->status,
                'coordinator_user_id' => $coordinator?->id,
            ]
        );

        $org->setAttribute('shelters_count', 0);
        $org->setAttribute('resources_count', 0);
        $org->setAttribute('volunteers_count', 0);

        return response()->json([
            'message' => $coordinator
                ? 'Organization and coordinator account created successfully.'
                : 'Organization created successfully.',
            'organization' => $this->formatOrganizationSummary($org),
            'coordinator_user' => $coordinator ? $this->formatUserPayload($coordinator) : null,
        ], 201);
    }

    private function formatOrganizationSummary(Organization $org): array
    {
        return [
            'id' => $org->id,
            'name' => $org->name,
            'type' => $org->type,
            'registration_number' => $org->registration_number,
            'email' => $org->email,
            'phone' => $org->phone,
            'area' => $org->area,
            'status' => $org->status,
            'description' => $org->description,
            'shelters_count' => (int) ($org->shelters_count ?? 0),
            'resources_count' => (int) ($org->resources_count ?? 0),
            'volunteers_count' => (int) ($org->volunteers_count ?? 0),
            'requests_count' => EmergencyRequest::where('organization_id', $org->id)->count(),
            'distributions_count' => Distribution::where('organization_id', $org->id)->count(),
            'created_at' => $org->created_at?->toIso8601String(),
        ];
    }

    /**
     * Show detailed organization profile and recent relief activities (read-only oversight).
     */
    public function showOrganization(int $id): JsonResponse
    {
        $org = Organization::with(['shelters', 'volunteers'])->find($id);
        if (!$org) {
            return response()->json(['message' => 'Organization not found.'], 404);
        }

        $recentRequests = EmergencyRequest::where('organization_id', $org->id)
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        $recentDistributions = Distribution::with('resource')
            ->where('organization_id', $org->id)
            ->orderByDesc('distribution_id')
            ->limit(15)
            ->get();

        return response()->json([
            'organization' => $org,
            'stats' => [
                'shelters_count' => $org->shelters->count(),
                'volunteers_count' => $org->volunteers->count(),
                'resources_count' => Resource::where('organization_id', $org->id)->count(),
                'total_resource_units' => (int) Resource::where('organization_id', $org->id)->sum('quantity_available'),
                'distributions_count' => Distribution::where('organization_id', $org->id)->count(),
            ],
            'recent_requests' => $recentRequests,
            'recent_distributions' => $recentDistributions,
        ]);
    }

    /**
     * Activate, suspend, or return organization to pending verification.
     */
    public function updateOrganizationStatus(Request $request, int $id): JsonResponse
    {
        $org = Organization::find($id);
        if (!$org) {
            return response()->json(['message' => 'Organization not found.'], 404);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:active,pending_verification,suspended'],
        ]);

        $previous = $org->status;
        $org->update(['status' => $validated['status']]);

        $this->logAdminAction(
            $request,
            'organization_status_updated',
            'organization',
            $org->id,
            "Organization '{$org->name}' status changed from {$previous} to {$validated['status']}.",
            ['from_status' => $previous, 'to_status' => $validated['status']]
        );

        return response()->json([
            'message' => "Organization status updated to {$validated['status']}.",
            'organization' => $org->fresh(),
        ]);
    }

    /**
     * List all registered users (Admins, Organizations, Camp Admins, Volunteers).
     */
    public function users(Request $request): JsonResponse
    {
        $query = User::with(['organization', 'shelter', 'volunteer'])->orderByDesc('id');

        if ($request->filled('role')) {
            $role = strtolower((string) $request->query('role'));
            if ($role === 'camp_admin') {
                $query->whereIn('role', ['camp_head', 'camp_admin']);
            } else {
                $query->where('role', $role);
            }
        }
        if ($request->filled('status')) {
            $status = strtolower((string) $request->query('status'));
            if ($status === 'active') {
                $query->where(fn ($q) => $q->where('is_active', true)->orWhereNull('is_active'));
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            }
        }
        if ($request->filled('search')) {
            $s = '%' . trim((string) $request->query('search')) . '%';
            $query->where(fn ($q) => $q->where('name', 'like', $s)->orWhere('email', 'like', $s));
        }

        $users = [];
        foreach ($query->get() as $u) {
            /** @var User $u */
            $users[] = $this->formatUserPayload($u);
        }

        return response()->json([
            'users' => $users,
            'organizations' => Organization::orderBy('name')->get(['id', 'name']),
            'shelters' => Shelter::orderBy('shelter_name')->get(['shelter_id', 'shelter_name', 'area']),
        ]);
    }

    /**
     * Create a new user account of any supported role (Admin, Organization, Camp Admin, Volunteer).
     */
    public function storeUser(StoreUserRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $role = $validated['role'];
        $isActive = array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true;

        $organizationId = $validated['organization_id'] ?? null;
        $shelterId = $validated['shelter_id'] ?? null;

        if ($role === 'admin') {
            $organizationId = null;
            $shelterId = null;
        } elseif ($role === 'organization') {
            $shelterId = null;
        } elseif (in_array($role, ['camp_head', 'camp_admin'], true) && $shelterId && !$organizationId) {
            $organizationId = Shelter::find($shelterId)?->organization_id;
        }

        $created = DB::transaction(function () use ($validated, $role, $isActive, $organizationId, $shelterId) {
            $user = User::create([
                'name' => trim((string) $validated['name']),
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => $role,
                'is_active' => $isActive,
                'organization_id' => $organizationId,
                'shelter_id' => $shelterId,
            ]);

            if ($role === 'volunteer') {
                $shelterArea = $shelterId ? Shelter::find($shelterId)?->area : null;
                $volunteer = Volunteer::create([
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'phone' => trim((string) ($validated['phone'] ?? '')),
                    'skills' => filled($validated['skills'] ?? null) ? trim((string) $validated['skills']) : 'General Relief',
                    'experience_years' => (int) ($validated['experience_years'] ?? 0),
                    'assigned_area' => filled($validated['assigned_area'] ?? null)
                        ? trim((string) $validated['assigned_area'])
                        : ($shelterArea ?: 'Unassigned'),
                    'organization_id' => $organizationId,
                    'shelter_id' => $shelterId,
                    'is_available' => true,
                    'assignment_status' => 'available',
                    'created_at' => now(),
                ]);

                $volunteerCode = sprintf('VOL-%s-%04d', now()->format('Y'), $volunteer->volunteer_id);
                $volunteer->update(['volunteer_code' => $volunteerCode]);
                $user->update(['volunteer_id' => $volunteer->volunteer_id]);
            }

            return $user->fresh(['organization', 'shelter', 'volunteer']);
        });

        $this->logAdminAction(
            $request,
            'user_created',
            'user',
            $created->id,
            "Created {$created->role} user '{$created->email}'.",
            [
                'role' => $created->role,
                'organization_id' => $created->organization_id,
                'shelter_id' => $created->shelter_id,
                'volunteer_id' => $created->volunteer_id,
            ]
        );

        return response()->json([
            'message' => 'User account created successfully.',
            'user' => $this->formatUserPayload($created),
        ], 201);
    }

    private function formatUserPayload(User $u): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $u->role,
            'is_active' => $u->is_active !== false,
            'organization_id' => $u->organization_id,
            'shelter_id' => $u->shelter_id,
            'volunteer_id' => $u->volunteer_id,
            'organization_name' => $u->organization?->name,
            'shelter_name' => $u->shelter?->shelter_name,
            'volunteer_code' => $u->volunteer?->volunteer_code,
            'created_at' => $u->created_at?->toIso8601String(),
        ];
    }

    /**
     * Activate or deactivate a user account (protecting current admin from self-lockout).
     */
    public function updateUserStatus(Request $request, int $id): JsonResponse
    {
        $target = User::find($id);
        if (!$target) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        if ((int) $target->id === (int) $request->user()->id && !$validated['is_active']) {
            return response()->json(['message' => 'You cannot deactivate your own administrator account.'], 422);
        }

        $target->update(['is_active' => (bool) $validated['is_active']]);
        if (!$validated['is_active']) {
            $target->tokens()->delete();
        }

        $state = $validated['is_active'] ? 'activated' : 'deactivated';
        $this->logAdminAction(
            $request,
            "user_{$state}",
            'user',
            $target->id,
            "User '{$target->email}' ({$target->role}) was {$state}.",
            ['is_active' => (bool) $validated['is_active']]
        );

        return response()->json([
            'message' => "User account {$state} successfully.",
            'user' => [
                'id' => $target->id,
                'name' => $target->name,
                'email' => $target->email,
                'role' => $target->role,
                'is_active' => (bool) $target->is_active,
            ],
        ]);
    }

    /**
     * Update a user's role and optional organization/shelter assignment.
     */
    public function updateUserRole(Request $request, int $id): JsonResponse
    {
        $target = User::find($id);
        if (!$target) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        $validated = $request->validate([
            'role' => ['required', 'in:admin,organization,camp_head,camp_admin,volunteer'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'shelter_id' => ['nullable', 'integer', 'exists:shelters,shelter_id'],
        ]);

        if ((int) $target->id === (int) $request->user()->id && $validated['role'] !== 'admin') {
            return response()->json(['message' => 'You cannot remove your own administrator role.'], 422);
        }

        $previousRole = $target->role;
        $target->update([
            'role' => $validated['role'],
            'organization_id' => array_key_exists('organization_id', $validated) ? $validated['organization_id'] : $target->organization_id,
            'shelter_id' => array_key_exists('shelter_id', $validated) ? $validated['shelter_id'] : $target->shelter_id,
        ]);

        $this->logAdminAction(
            $request,
            'user_role_updated',
            'user',
            $target->id,
            "User '{$target->email}' role changed from {$previousRole} to {$validated['role']}.",
            ['from_role' => $previousRole, 'to_role' => $validated['role']]
        );

        return response()->json([
            'message' => "User role updated to {$validated['role']}.",
            'user' => $target->fresh(['organization', 'shelter']),
        ]);
    }

    /**
     * List all disaster events with linked SOS request counts.
     */
    public function disasters(Request $request): JsonResponse
    {
        $query = DisasterEvent::withCount('emergencyRequests')->orderByDesc('id');

        if ($request->filled('status')) {
            $status = strtolower((string) $request->query('status'));
            if ($status === 'completed') {
                $query->whereIn('status', ['completed', 'resolved', 'closed']);
            } else {
                $query->where('status', $status);
            }
        }
        if ($request->filled('type')) {
            $query->where('type', strtolower((string) $request->query('type')));
        }

        return response()->json(['disasters' => $query->get()]);
    }

    /**
     * Create a new disaster event as Administrator.
     */
    public function storeDisaster(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'type' => ['required', 'string', 'max:100'],
            'severity' => ['required', 'in:low,medium,high,critical'],
            'status' => ['nullable', 'in:active,monitoring,resolved,completed,closed'],
            'location_name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'radius_km' => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'affected_population' => ['nullable', 'integer', 'min:0'],
            'started_at' => ['nullable', 'date'],
            'ended_at' => ['nullable', 'date'],
        ]);

        $slug = Str::slug($validated['title']) . '-' . strtolower(Str::random(6));
        $event = DisasterEvent::create([
            'title' => $validated['title'],
            'slug' => $slug,
            'type' => strtolower($validated['type']),
            'severity' => strtolower($validated['severity']),
            'status' => strtolower($validated['status'] ?? 'active'),
            'location_name' => $validated['location_name'],
            'description' => $validated['description'] ?? null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'radius_km' => $validated['radius_km'] ?? null,
            'affected_population' => (int) ($validated['affected_population'] ?? 0),
            'started_at' => $validated['started_at'] ?? now(),
            'ended_at' => $validated['ended_at'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        $this->logAdminAction(
            $request,
            'disaster_created',
            'disaster_event',
            $event->id,
            "Created disaster event '{$event->title}' ({$event->type}, {$event->severity}) at {$event->location_name}."
        );

        return response()->json([
            'message' => 'Disaster event created successfully.',
            'disaster' => $event,
        ], 201);
    }

    /**
     * Update disaster event details or status.
     */
    public function updateDisaster(Request $request, int $id): JsonResponse
    {
        $event = DisasterEvent::find($id);
        if (!$event) {
            return response()->json(['message' => 'Disaster event not found.'], 404);
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:200'],
            'type' => ['sometimes', 'required', 'string', 'max:100'],
            'severity' => ['sometimes', 'required', 'in:low,medium,high,critical'],
            'status' => ['sometimes', 'required', 'in:active,monitoring,resolved,completed,closed'],
            'location_name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'radius_km' => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'affected_population' => ['nullable', 'integer', 'min:0'],
            'started_at' => ['nullable', 'date'],
            'ended_at' => ['nullable', 'date'],
        ]);

        if (isset($validated['status']) && in_array($validated['status'], ['resolved', 'completed', 'closed'], true) && empty($validated['ended_at']) && !$event->ended_at) {
            $validated['ended_at'] = now();
        }

        $event->update($validated);

        $this->logAdminAction(
            $request,
            'disaster_updated',
            'disaster_event',
            $event->id,
            "Updated disaster event '{$event->title}' (status: {$event->status}, severity: {$event->severity})."
        );

        return response()->json([
            'message' => 'Disaster event updated successfully.',
            'disaster' => $event->fresh(),
        ]);
    }

    /**
     * Filterable SOS & emergency rescue requests directory for Admin coordination.
     */
    public function sosRequests(Request $request): JsonResponse
    {
        $query = EmergencyRequest::with(['disasterEvent', 'shelter', 'organization', 'assignedVolunteer'])
            ->orderByDesc('id');

        if ($request->filled('severity')) {
            $query->where('priority', strtolower((string) $request->query('severity')));
        }
        if ($request->filled('status')) {
            $query->where('status', strtolower((string) $request->query('status')));
        }
        if ($request->filled('location')) {
            $loc = '%' . trim((string) $request->query('location')) . '%';
            $query->where('location_name', 'like', $loc);
        }
        if ($request->filled('disaster_type')) {
            $dtype = strtolower(trim((string) $request->query('disaster_type')));
            $query->where(function ($q) use ($dtype) {
                $q->whereHas('disasterEvent', fn ($dq) => $dq->whereRaw('LOWER(type) = ?', [$dtype]))
                    ->orWhereRaw('LOWER(request_type) LIKE ?', ["%{$dtype}%"]);
            });
        }
        if ($request->boolean('unassigned')) {
            $query->whereNull('assigned_volunteer_id')
                ->whereNotIn('status', self::TERMINAL_SOS_STATUSES);
        }
        if ($request->filled('search')) {
            $s = '%' . trim((string) $request->query('search')) . '%';
            $query->where(fn ($q) => $q->where('request_number', 'like', $s)
                ->orWhere('description', 'like', $s)
                ->orWhere('location_name', 'like', $s));
        }

        $requests = [];
        foreach ($query->get() as $r) {
            /** @var EmergencyRequest $r */
            $requests[] = $this->formatSosRequest($r);
        }

        return response()->json([
            'requests' => $requests,
            'organizations' => Organization::where('status', 'active')->orderBy('name')->get(['id', 'name', 'area']),
            'volunteers' => Volunteer::orderByDesc('is_available')->orderBy('name')->get(['volunteer_id', 'volunteer_code', 'name', 'skills', 'is_available', 'assignment_status', 'organization_id']),
            'disaster_events' => DisasterEvent::orderByDesc('id')->get(['id', 'title', 'type', 'severity', 'status']),
        ]);
    }

    /**
     * Detailed emergency request view including history timeline and assignment records.
     */
    public function showSosRequest(int $id): JsonResponse
    {
        $req = EmergencyRequest::with(['disasterEvent', 'shelter', 'organization', 'assignedVolunteer', 'statusHistories.changedByUser', 'assignments.volunteer'])
            ->find($id);

        if (!$req) {
            return response()->json(['message' => 'Emergency request not found.'], 404);
        }

        return response()->json([
            'request' => $this->formatSosRequest($req, true),
        ]);
    }

    /**
     * Prioritize, assign an organization/volunteer, or update status of an emergency request.
     */
    public function updateSosRequest(Request $request, int $id): JsonResponse
    {
        $alert = EmergencyRequest::find($id);
        if (!$alert) {
            return response()->json(['message' => 'Emergency request not found.'], 404);
        }

        $validated = $request->validate([
            'priority' => ['sometimes', 'in:low,medium,high,critical'],
            'status' => ['sometimes', 'in:submitted,pending,pending_approval,approved,assigned,accepted,in_progress,resolved,fulfilled,rejected,cancelled'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'disaster_event_id' => ['nullable', 'integer', 'exists:disaster_events,id'],
            'volunteer_id' => ['nullable', 'integer', 'exists:volunteers,volunteer_id'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if (!empty($validated['volunteer_id'])) {
            $conflict = $this->assignVolunteerToRequestInternal(
                (int) $validated['volunteer_id'],
                $alert->id,
                $request->user()->id,
                $validated['note'] ?? null
            );
            if ($conflict instanceof JsonResponse) {
                return $conflict;
            }
            $alert = $alert->fresh();
        }

        $fromStatus = (string) $alert->status;
        $targetStatus = $validated['status'] ?? null;

        DB::transaction(function () use ($alert, $validated, $targetStatus, $fromStatus, $request) {
            $updates = [];
            foreach (['priority', 'organization_id', 'disaster_event_id'] as $field) {
                if (array_key_exists($field, $validated)) {
                    $updates[$field] = $validated[$field];
                }
            }
            if ($targetStatus !== null && $targetStatus !== $fromStatus) {
                $updates['status'] = $targetStatus;
            }
            if ($updates !== []) {
                $alert->update($updates);
            }

            if ($targetStatus !== null && $targetStatus !== $fromStatus) {
                EmergencyRequestStatusHistory::create([
                    'emergency_request_id' => $alert->id,
                    'from_status' => $fromStatus,
                    'to_status' => $targetStatus,
                    'changed_by' => $request->user()->id,
                    'note' => $validated['note'] ?? 'Updated by Admin.',
                    'changed_at' => now(),
                ]);
            }
        });

        $fresh = $alert->fresh(['disasterEvent', 'shelter', 'organization', 'assignedVolunteer', 'statusHistories']);
        $this->logAdminAction(
            $request,
            'sos_request_updated',
            'emergency_request',
            $fresh->id,
            "Updated SOS {$fresh->request_number} (priority: {$fresh->priority}, status: {$fresh->status})."
        );

        return response()->json([
            'message' => 'Emergency request updated successfully.',
            'request' => $this->formatSosRequest($fresh, true),
        ]);
    }

    /**
     * Identify eligible nearby volunteers for a specific SOS request.
     */
    public function nearbyVolunteersForSos(
        NearbyVolunteersRequest $request,
        int $id,
        NearbyVolunteerService $nearbyService
    ): JsonResponse {
        $sos = EmergencyRequest::with('shelter')->find($id);
        if (! $sos) {
            return response()->json(['message' => 'Emergency request not found.'], 404);
        }

        try {
            $result = $nearbyService->findNearbyForSos($sos, $request->user(), $request->nearbyOptions());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    /**
     * System-wide Bengaluru Eastern Corridor simulation overview, markers, and scenario checks.
     */
    public function bengaluruSimulation(Request $request, SimulationScenarioService $simulationService): JsonResponse
    {
        return response()->json($simulationService->buildSimulationSnapshot($request->user()));
    }

    /**
     * Rescue coordination view: unassigned SOS, active/completed assignments, and volunteer availability.
     */
    public function rescueCoordination(): JsonResponse
    {
        $unassigned = [];
        $unassignedRows = EmergencyRequest::with(['disasterEvent', 'organization'])
            ->whereNull('assigned_volunteer_id')
            ->whereNotIn('status', self::TERMINAL_SOS_STATUSES)
            ->orderByRaw("CASE priority WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END")
            ->orderByDesc('id')
            ->get();
        foreach ($unassignedRows as $r) {
            /** @var EmergencyRequest $r */
            $unassigned[] = $this->formatSosRequest($r);
        }

        $assignments = VolunteerAssignment::with(['volunteer', 'emergencyRequest.disasterEvent', 'shelter', 'assignedByUser'])
            ->orderByDesc('id')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'volunteer_id' => $a->volunteer_id,
                'volunteer_name' => $a->volunteer?->name,
                'volunteer_code' => $a->volunteer?->volunteer_code,
                'volunteer_phone' => $a->volunteer?->phone,
                'assignment_type' => $a->assignment_type,
                'status' => $a->status,
                'notes' => $a->notes,
                'rejection_reason' => $a->rejection_reason,
                'assigned_by' => $a->assignedByUser?->name,
                'assigned_at' => $a->assigned_at?->toIso8601String(),
                'responded_at' => $a->responded_at?->toIso8601String(),
                'completed_at' => $a->completed_at?->toIso8601String(),
                'emergency_request' => $a->emergencyRequest ? [
                    'id' => $a->emergencyRequest->id,
                    'request_number' => $a->emergencyRequest->request_number,
                    'request_type' => $a->emergencyRequest->request_type,
                    'location_name' => $a->emergencyRequest->location_name,
                    'priority' => $a->emergencyRequest->priority,
                    'status' => $a->emergencyRequest->status,
                    'people_affected' => $a->emergencyRequest->people_affected,
                    'disaster_type' => $a->emergencyRequest->disasterEvent?->type,
                ] : null,
                'shelter' => $a->shelter ? [
                    'shelter_id' => $a->shelter->shelter_id,
                    'shelter_name' => $a->shelter->shelter_name,
                    'area' => $a->shelter->area,
                ] : null,
            ]);

        $volunteers = Volunteer::with('organization')
            ->orderByDesc('is_available')
            ->orderBy('name')
            ->get()
            ->map(function ($v) {
                $hasActiveTask = VolunteerAssignment::where('volunteer_id', $v->volunteer_id)
                    ->where('assignment_type', 'emergency_request')
                    ->whereIn('status', self::ACTIVE_RESCUE_STATUSES)
                    ->exists();

                return [
                    'volunteer_id' => $v->volunteer_id,
                    'volunteer_code' => $v->volunteer_code,
                    'name' => $v->name,
                    'phone' => $v->phone,
                    'skills' => $v->skills,
                    'assigned_area' => $v->assigned_area,
                    'is_available' => (bool) $v->is_available,
                    'assignment_status' => $v->assignment_status,
                    'has_active_rescue' => $hasActiveTask,
                    'organization_name' => $v->organization?->name,
                ];
            });

        return response()->json([
            'unassigned_requests' => $unassigned,
            'assignments' => $assignments,
            'volunteers' => $volunteers,
        ]);
    }

    /**
     * Admin assigns an available volunteer to an emergency rescue request.
     */
    public function assignRescueVolunteer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'volunteer_id' => ['required', 'integer', 'exists:volunteers,volunteer_id'],
            'emergency_request_id' => ['required', 'integer', 'exists:emergency_requests,id'],
            'assistance_category' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->assignVolunteerToRequestInternal(
            (int) $validated['volunteer_id'],
            (int) $validated['emergency_request_id'],
            $request->user()->id,
            $validated['notes'] ?? null,
            $validated['assistance_category'] ?? null
        );

        if ($result instanceof JsonResponse) {
            return $result;
        }

        $this->logAdminAction(
            $request,
            'rescue_volunteer_assigned',
            'volunteer_assignment',
            $result->id,
            "Assigned volunteer {$result->volunteer->name} to {$result->emergencyRequest->request_number}."
        );

        return response()->json([
            'message' => 'Volunteer assigned to rescue operation.',
            'assignment' => $result,
        ], 201);
    }

    /**
     * Read-only system-wide Relief Camp monitoring including assigned Camp Admin accounts.
     */
    public function camps(Request $request): JsonResponse
    {
        $query = Shelter::with('organization')->orderBy('shelter_id');

        if ($request->filled('status')) {
            $query->where('status', strtoupper((string) $request->query('status')));
        }
        if ($request->filled('organization_id')) {
            $query->where('organization_id', (int) $request->query('organization_id'));
        }
        if ($request->filled('search')) {
            $s = '%' . trim((string) $request->query('search')) . '%';
            $query->where(fn ($q) => $q->where('shelter_name', 'like', $s)->orWhere('area', 'like', $s)->orWhere('address', 'like', $s));
        }

        $campAdminsByShelter = User::whereIn('role', ['camp_head', 'camp_admin'])
            ->whereNotNull('shelter_id')
            ->get()
            ->groupBy('shelter_id');

        $camps = $query->get()->map(function ($s) use ($campAdminsByShelter) {
            return $this->formatAdminCampPayload($s, $campAdminsByShelter->get($s->shelter_id, collect()));
        });

        return response()->json([
            'camps' => $camps,
            'organizations' => Organization::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Register a new relief camp at the platform governance level.
     */
    public function storeCamp(StoreAdminCampRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $capacity = (int) $validated['capacity'];
        $occupancy = (int) ($validated['current_occupancy'] ?? 0);
        $status = $validated['status'] ?? ($occupancy >= $capacity ? 'FULL' : 'OPEN');

        $camp = Shelter::create([
            'shelter_name' => trim((string) $validated['shelter_name']),
            'camp_type' => $validated['camp_type'] ?? 'relief_camp',
            'area' => trim((string) $validated['area']),
            'address' => isset($validated['address']) ? trim((string) $validated['address']) : null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'capacity' => $capacity,
            'current_occupancy' => $occupancy,
            'status' => $status,
            'has_food' => (bool) ($validated['has_food'] ?? true),
            'has_water' => (bool) ($validated['has_water'] ?? true),
            'has_medical' => (bool) ($validated['has_medical'] ?? false),
            'contact_person' => isset($validated['contact_person']) ? trim((string) $validated['contact_person']) : null,
            'contact_phone' => isset($validated['contact_phone']) ? trim((string) $validated['contact_phone']) : null,
            'organization_id' => $validated['organization_id'] ?? null,
        ]);

        $fresh = $camp->fresh('organization');
        $this->logAdminAction(
            $request,
            'camp_created',
            'shelter',
            $fresh->shelter_id,
            "Registered relief camp '{$fresh->shelter_name}' ({$fresh->area}).",
            ['organization_id' => $fresh->organization_id]
        );

        return response()->json([
            'message' => "Relief camp '{$fresh->shelter_name}' registered successfully.",
            'camp' => $this->formatAdminCampPayload($fresh, collect()),
        ], 201);
    }

    /**
     * Update a relief camp's GPS coordinates, district, address, capacity, operational status, or organization.
     */
    public function updateCamp(UpdateAdminCampRequest $request, int $id): JsonResponse
    {
        $shelter = Shelter::with('organization')->where('shelter_id', $id)->first();
        if (! $shelter) {
            return response()->json(['message' => 'Relief camp not found.'], 404);
        }

        $validated = $request->validated();
        $effectiveCapacity = (int) ($validated['capacity'] ?? $shelter->capacity);
        $effectiveOccupancy = (int) ($validated['current_occupancy'] ?? $shelter->current_occupancy);

        if ($effectiveOccupancy > $effectiveCapacity) {
            return response()->json([
                'message' => "Current occupancy ({$effectiveOccupancy}) cannot exceed capacity ({$effectiveCapacity}).",
                'errors' => ['current_occupancy' => ["Occupancy cannot exceed capacity ({$effectiveCapacity})."]],
            ], 422);
        }

        $nextLat = array_key_exists('latitude', $validated) ? $validated['latitude'] : $shelter->latitude;
        $nextLng = array_key_exists('longitude', $validated) ? $validated['longitude'] : $shelter->longitude;
        if (($nextLat === null) !== ($nextLng === null)) {
            return response()->json([
                'message' => 'Both latitude and longitude must be provided together.',
                'errors' => ['latitude' => ['Both latitude and longitude are required when setting GPS coordinates.']],
            ], 422);
        }

        $nextStatus = $validated['status'] ?? $shelter->status;
        if (! isset($validated['status']) && $shelter->status !== 'CLOSED') {
            $nextStatus = $effectiveOccupancy >= $effectiveCapacity ? 'FULL' : 'OPEN';
        }

        $updates = $validated;
        $updates['status'] = $nextStatus;
        $orgChanged = array_key_exists('organization_id', $validated);
        $newOrgId = $orgChanged && $validated['organization_id'] !== null
            ? (int) $validated['organization_id']
            : ($orgChanged ? null : ($shelter->organization_id !== null ? (int) $shelter->organization_id : null));

        DB::transaction(function () use ($shelter, $updates, $orgChanged, $newOrgId) {
            $shelter->update($updates);
            if ($orgChanged) {
                $this->syncCampOrganizationOwnership($shelter, $newOrgId);
            }
        });

        $fresh = $shelter->fresh('organization');
        $admins = User::whereIn('role', ['camp_head', 'camp_admin'])
            ->where('shelter_id', $fresh->shelter_id)
            ->get();

        $this->logAdminAction(
            $request,
            'camp_updated',
            'shelter',
            $fresh->shelter_id,
            "Updated relief camp '{$fresh->shelter_name}' ({$fresh->area}, status: {$fresh->status}).",
            ['organization_id' => $fresh->organization_id, 'status' => $fresh->status]
        );

        return response()->json([
            'message' => "Relief camp '{$fresh->shelter_name}' updated successfully.",
            'camp' => $this->formatAdminCampPayload($fresh, $admins),
        ]);
    }

    /**
     * Platform-wide volunteer registration & account status monitoring across organizations.
     */
    public function volunteers(Request $request): JsonResponse
    {
        $query = Volunteer::with([
            'user:id,email,is_active',
            'organization:id,name',
            'shelter:shelter_id,shelter_name,area',
            'preferredShelter:shelter_id,shelter_name,area',
        ])->orderByDesc('volunteer_id');

        if ($request->filled('organization_id')) {
            $query->where('organization_id', (int) $request->query('organization_id'));
        }

        if ($request->filled('search')) {
            $s = '%' . trim((string) $request->query('search')) . '%';
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', $s)
                    ->orWhere('volunteer_code', 'like', $s)
                    ->orWhere('skills', 'like', $s)
                    ->orWhere('assigned_area', 'like', $s);
            });
        }

        $volunteers = $query->get()->map(function (Volunteer $v) {
            return [
                'volunteer_id' => (int) $v->volunteer_id,
                'volunteer_code' => $v->volunteer_code ?? ('VOL-' . $v->volunteer_id),
                'user_id' => $v->user_id !== null ? (int) $v->user_id : null,
                'name' => $v->name,
                'email' => $v->user?->email,
                'user_is_active' => $v->user ? $v->user->is_active !== false : true,
                'phone' => $v->phone,
                'skills' => $v->skills,
                'assigned_area' => $v->assigned_area,
                'organization_id' => $v->organization_id !== null ? (int) $v->organization_id : null,
                'organization_name' => $v->organization?->name,
                'shelter_id' => $v->shelter_id !== null ? (int) $v->shelter_id : null,
                'shelter_name' => $v->shelter?->shelter_name,
                'preferred_shelter_name' => $v->preferredShelter?->shelter_name,
                'is_available' => (bool) $v->is_available,
                'assignment_status' => $v->assignment_status,
                'location_shared_at' => $v->location_shared_at?->toIso8601String(),
                'created_at' => $v->created_at ? Carbon::parse((string) $v->created_at)->toIso8601String() : null,
            ];
        })->values();

        return response()->json([
            'volunteers' => $volunteers,
            'organizations' => Organization::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Explicitly assign or transfer ownership of a relief camp to an Organization.
     */
    public function assignCampOrganization(Request $request, int $id): JsonResponse
    {
        $shelter = Shelter::where('shelter_id', $id)->first();
        if (!$shelter) {
            return response()->json(['message' => 'Relief camp not found.'], 404);
        }

        $validated = $request->validate([
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
        ]);

        $newOrgId = $validated['organization_id'] !== null ? (int) $validated['organization_id'] : null;
        $previousOrgId = $shelter->organization_id !== null ? (int) $shelter->organization_id : null;

        DB::transaction(function () use ($shelter, $newOrgId) {
            $shelter->update(['organization_id' => $newOrgId]);
            $this->syncCampOrganizationOwnership($shelter, $newOrgId);
        });

        $fresh = $shelter->fresh('organization');
        $orgLabel = $fresh->organization?->name ?? 'Unassigned (Central)';

        $this->logAdminAction(
            $request,
            'camp_organization_assigned',
            'shelter',
            $shelter->shelter_id,
            "Assigned relief camp '{$shelter->shelter_name}' to {$orgLabel}.",
            ['from_organization_id' => $previousOrgId, 'to_organization_id' => $newOrgId]
        );

        return response()->json([
            'message' => "Relief camp '{$shelter->shelter_name}' ownership updated to {$orgLabel}.",
            'camp' => [
                'shelter_id' => $fresh->shelter_id,
                'shelter_name' => $fresh->shelter_name,
                'organization_id' => $fresh->organization_id,
                'organization_name' => $fresh->organization?->name,
            ],
        ]);
    }

    private function syncCampOrganizationOwnership(Shelter $shelter, ?int $newOrgId): void
    {
        if ($newOrgId !== null) {
            EmergencyRequest::where('shelter_id', $shelter->shelter_id)
                ->whereNull('organization_id')
                ->update(['organization_id' => $newOrgId]);

            User::whereIn('role', ['camp_head', 'camp_admin'])
                ->where('shelter_id', $shelter->shelter_id)
                ->update(['organization_id' => $newOrgId]);
        }
    }

    private function formatAdminCampPayload(Shelter $s, $admins): array
    {
        $cap = max(1, (int) $s->capacity);
        $occ = (int) $s->current_occupancy;

        return [
            'shelter_id' => $s->shelter_id,
            'shelter_name' => $s->shelter_name,
            'camp_type' => $s->camp_type ?? 'shelter',
            'area' => $s->area,
            'address' => $s->address,
            'latitude' => $s->latitude !== null ? (float) $s->latitude : null,
            'longitude' => $s->longitude !== null ? (float) $s->longitude : null,
            'capacity' => (int) $s->capacity,
            'current_occupancy' => $occ,
            'available_capacity' => max(0, (int) $s->capacity - $occ),
            'occupancy_percent' => min(100, (int) round(($occ / $cap) * 100)),
            'status' => $s->status,
            'has_food' => (bool) ($s->has_food ?? true),
            'has_water' => (bool) ($s->has_water ?? true),
            'has_medical' => (bool) ($s->has_medical ?? false),
            'contact_person' => $s->contact_person,
            'contact_phone' => $s->contact_phone,
            'organization_id' => $s->organization_id,
            'organization_name' => $s->organization?->name,
            'camp_admins' => collect($admins)->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
            ])->values()->all(),
        ];
    }

    /**
     * System-wide read-only resource monitoring (inventory, shortages, and org/camp requests).
     */
    public function resources(Request $request): JsonResponse
    {
        $query = Resource::with('organization')->orderBy('quantity_available');

        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }
        if ($request->filled('organization_id')) {
            $query->where('organization_id', (int) $request->query('organization_id'));
        }
        if ($request->boolean('shortages_only')) {
            $query->where('quantity_available', '<=', self::LOW_STOCK_THRESHOLD);
        }

        $resources = $query->get()->map(fn ($r) => [
            'resource_id' => $r->resource_id,
            'item_name' => $r->item_name,
            'category' => $r->category,
            'quantity_available' => (int) $r->quantity_available,
            'unit' => $r->unit,
            'warehouse_location' => $r->warehouse_location,
            'organization_id' => $r->organization_id,
            'organization_name' => $r->organization?->name ?? 'Unassigned',
            'is_shortage' => (int) $r->quantity_available <= self::LOW_STOCK_THRESHOLD,
            'last_updated' => $r->last_updated,
        ]);

        $reliefRequests = ReliefRequest::orderByDesc('created_at')->get();
        $supplyRequests = [];
        if (Schema::hasTable('supply_requests')) {
            $supplyQuery = DB::table('supply_requests')
                ->leftJoin('shelters', 'supply_requests.shelter_id', '=', 'shelters.shelter_id')
                ->leftJoin('organizations', 'shelters.organization_id', '=', 'organizations.id')
                ->leftJoin('users', 'supply_requests.requested_by', '=', 'users.id')
                ->select(
                    'supply_requests.id',
                    'supply_requests.shelter_id',
                    'supply_requests.status',
                    'supply_requests.rejection_reason',
                    'supply_requests.created_at',
                    'shelters.shelter_name',
                    'shelters.organization_id',
                    'organizations.name as organization_name',
                    'users.name as requested_by_name'
                );

            if ($request->filled('organization_id')) {
                $supplyQuery->where('shelters.organization_id', (int) $request->query('organization_id'));
            }

            $supplyRequests = $supplyQuery
                ->orderByDesc('supply_requests.id')
                ->get()
                ->all();
        }

        $categorySummary = Resource::select('category', DB::raw('SUM(quantity_available) as total_units'), DB::raw('COUNT(*) as item_count'))
            ->groupBy('category')
            ->get();

        $pendingSupply = collect($supplyRequests)
            ->filter(fn ($r) => in_array(strtolower((string) $r->status), ['pending', 'pending_review'], true))
            ->count();
        $fulfilledSupply = collect($supplyRequests)
            ->filter(fn ($r) => in_array(strtolower((string) $r->status), ['fulfilled', 'completed'], true))
            ->count();

        return response()->json([
            'summary' => [
                'total_items' => Resource::count(),
                'total_units' => (int) Resource::sum('quantity_available'),
                'shortage_items_count' => Resource::where('quantity_available', '<=', self::LOW_STOCK_THRESHOLD)->count(),
                'pending_requests_count' => $reliefRequests->where('status', 'pending')->count() + $pendingSupply,
                'fulfilled_requests_count' => $reliefRequests->whereIn('status', ['fulfilled', 'completed'])->count() + $fulfilledSupply,
            ],
            'category_summary' => $categorySummary,
            'resources' => $resources,
            'relief_requests' => $reliefRequests,
            'supply_requests' => $supplyRequests,
            'organizations' => Organization::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Real database analytics across SOS, disasters, organizations, volunteers, camps, and resources.
     */
    public function reports(): JsonResponse
    {
        $allRequests = EmergencyRequest::all();
        $pendingCount = $allRequests->filter(fn ($r) => in_array(strtolower((string) $r->status), ['pending', 'submitted', 'pending_approval'], true))->count();
        $activeCount = $allRequests->filter(fn ($r) => in_array(strtolower((string) $r->status), ['assigned', 'accepted', 'in_progress', 'approved'], true))->count();
        $completedCount = $allRequests->filter(fn ($r) => in_array(strtolower((string) $r->status), ['resolved', 'fulfilled', 'completed'], true))->count();

        $disasterStats = DisasterEvent::withCount('emergencyRequests')
            ->orderByDesc('emergency_requests_count')
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'title' => $e->title,
                'type' => $e->type,
                'severity' => $e->severity,
                'status' => $e->status,
                'requests_count' => (int) $e->emergency_requests_count,
                'resolved_count' => EmergencyRequest::where('disaster_event_id', $e->id)->whereIn('status', ['resolved', 'fulfilled'])->count(),
            ]);

        $orgStats = Organization::orderBy('name')->get()->map(function ($org) {
            return [
                'id' => $org->id,
                'name' => $org->name,
                'status' => $org->status,
                'shelters_count' => Shelter::where('organization_id', $org->id)->count(),
                'volunteers_count' => Volunteer::where('organization_id', $org->id)->count(),
                'resources_units' => (int) Resource::where('organization_id', $org->id)->sum('quantity_available'),
                'distributions_count' => Distribution::where('organization_id', $org->id)->count(),
                'requests_handled' => EmergencyRequest::where('organization_id', $org->id)->count(),
            ];
        });

        $assignmentStats = VolunteerAssignment::select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->get()
            ->map(fn ($r) => ['status' => $r->status, 'count' => (int) $r->count]);

        $campStats = Shelter::orderBy('shelter_name')->get()->map(function ($s) {
            $cap = max(1, (int) $s->capacity);
            return [
                'shelter_id' => $s->shelter_id,
                'shelter_name' => $s->shelter_name,
                'area' => $s->area,
                'capacity' => (int) $s->capacity,
                'current_occupancy' => (int) $s->current_occupancy,
                'occupancy_percent' => min(100, (int) round(((int) $s->current_occupancy / $cap) * 100)),
                'status' => $s->status,
            ];
        });

        $resourceStats = Resource::select('category', DB::raw('SUM(quantity_available) as available_units'), DB::raw('COUNT(*) as sku_count'))
            ->groupBy('category')
            ->get();

        return response()->json([
            'rescue_summary' => [
                'total' => $allRequests->count(),
                'pending' => $pendingCount,
                'active' => $activeCount,
                'completed' => $completedCount,
                'rejected_or_cancelled' => $allRequests->filter(fn ($r) => in_array(strtolower((string) $r->status), ['rejected', 'cancelled'], true))->count(),
            ],
            'disaster_wise_rescues' => $disasterStats,
            'organization_wise_activities' => $orgStats,
            'volunteer_assignments' => [
                'by_status' => $assignmentStats,
                'total_assignments' => VolunteerAssignment::count(),
                'activity_reports_count' => VolunteerActivityReport::count(),
            ],
            'camp_occupancy' => $campStats,
            'resource_summary' => [
                'by_category' => $resourceStats,
                'total_distributions' => Distribution::count(),
                'total_units_distributed' => (int) Distribution::sum('quantity_distributed'),
            ],
        ]);
    }

    /**
     * System-wide activity logs merging Admin actions and live operational events.
     */
    public function activityLogs(Request $request): JsonResponse
    {
        $category = strtolower((string) $request->query('category', 'all'));
        $feed = $this->buildUnifiedActivityFeed();

        if ($category !== 'all' && $category !== '') {
            $feed = array_values(array_filter($feed, fn ($item) => $item['category'] === $category));
        }

        return response()->json(['logs' => $feed]);
    }

    private function assignVolunteerToRequestInternal(
        int $volunteerId,
        int $emergencyRequestId,
        int $assignedByUserId,
        ?string $notes,
        ?string $assistanceCategory = null
    ): VolunteerAssignment|JsonResponse {
        $volunteer = Volunteer::with('user')->findOrFail($volunteerId);
        $alert = EmergencyRequest::with('shelter')->findOrFail($emergencyRequestId);
        $assignedBy = User::findOrFail($assignedByUserId);

        try {
            return $this->dispatchService->assignVolunteerToEmergency(
                $volunteer,
                $alert,
                $assignedBy,
                $notes,
                null,
                $assistanceCategory
            );
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 409);
        }
    }

    private function formatSosRequest(EmergencyRequest $r, bool $withHistory = false): array
    {
        $r->loadMissing(['assignments.volunteer']);
        $data = [
            'id' => $r->id,
            'request_number' => $r->request_number,
            'simulation_code' => $r->simulation_code,
            'is_simulation' => (bool) ($r->is_simulation ?? false),
            'request_type' => $r->request_type,
            'emergency_type' => $r->emergency_type ?? $r->request_type,
            'required_resources' => $r->required_resources ?? [],
            'disaster_event_id' => $r->disaster_event_id,
            'disaster_title' => $r->disasterEvent?->title,
            'disaster_type' => $r->disasterEvent?->type ?? $r->request_type,
            'description' => $r->description,
            'location_name' => $r->location_name,
            'latitude' => $r->latitude,
            'longitude' => $r->longitude,
            'people_affected' => (int) ($r->people_affected ?? 1),
            'priority' => $r->priority,
            'status' => $r->status,
            'source' => $r->source ?? 'web',
            'requester_name' => $r->requester_name,
            'requester_phone' => $r->requester_phone,
            'organization_id' => $r->organization_id,
            'organization_name' => $r->organization?->name,
            'assigned_volunteer_id' => $r->assigned_volunteer_id,
            'assigned_volunteer_name' => $r->assignedVolunteer?->name,
            'assigned_volunteer_code' => $r->assignedVolunteer?->volunteer_code,
            'assigned_volunteers' => $r->assignments
                ->where('assignment_type', 'emergency_request')
                ->whereIn('status', ['assigned', 'accepted', 'in_progress', 'completed'])
                ->map(fn ($a) => [
                    'assignment_id' => $a->id,
                    'volunteer_id' => $a->volunteer_id,
                    'volunteer_code' => $a->volunteer?->volunteer_code ?? ('VOL-' . $a->volunteer_id),
                    'name' => $a->volunteer?->name,
                    'assistance_category' => $a->assistance_category,
                    'status' => $a->status,
                ])->values()->all(),
            'assistance_fulfillment' => $this->dispatchService->computeAssistanceFulfillment($r),
            'shelter_id' => $r->shelter_id,
            'shelter_name' => $r->shelter?->shelter_name,
            'created_at' => $r->created_at?->toIso8601String(),
        ];

        if ($withHistory && $r->relationLoaded('statusHistories')) {
            $data['status_histories'] = $r->statusHistories->map(fn ($h) => [
                'from_status' => $h->from_status,
                'to_status' => $h->to_status,
                'note' => $h->note,
                'changed_by' => $h->changedByUser?->name,
                'changed_at' => $h->changed_at?->toIso8601String(),
            ])->values();
        }

        return $data;
    }

    private function logAdminAction(
        Request $request,
        string $action,
        string $entityType,
        mixed $entityId,
        string $summary,
        array $metadata = []
    ): void {
        AdminActivityLog::create([
            'actor_user_id' => $request->user()?->id,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId !== null ? (string) $entityId : null,
            'summary' => $summary,
            'metadata' => $metadata,
        ]);
    }

    private function buildUnifiedActivityFeed(int $limit = 80): array
    {
        $items = [];
        $sourceLimit = static fn (int $default) => min($default, $limit);

        foreach (AdminActivityLog::with('actor')->orderByDesc('id')->limit($sourceLimit(30))->get() as $log) {
            $items[] = [
                'id' => 'admin-' . $log->id,
                'category' => 'admin',
                'action' => $log->action,
                'summary' => $log->summary,
                'actor' => $log->actor?->name ?? 'System Admin',
                'timestamp' => $log->created_at?->toIso8601String(),
            ];
        }

        foreach (EmergencyRequestStatusHistory::with(['emergencyRequest', 'changedByUser'])->orderByDesc('id')->limit($sourceLimit(25))->get() as $h) {
            $code = $h->emergencyRequest?->request_number ?? "#{$h->emergency_request_id}";
            $items[] = [
                'id' => 'sos-hist-' . $h->id,
                'category' => 'sos',
                'action' => 'rescue_status_update',
                'summary' => "Request {$code} status moved to {$h->to_status}" . ($h->note ? " ({$h->note})" : '.'),
                'actor' => $h->changedByUser?->name ?? 'System',
                'timestamp' => ($h->changed_at ?? $h->created_at)?->toIso8601String(),
            ];
        }

        foreach (EmergencyRequest::orderByDesc('id')->limit($sourceLimit(20))->get() as $req) {
            $items[] = [
                'id' => 'req-' . $req->id,
                'category' => 'sos',
                'action' => 'sos_submission',
                'summary' => "SOS {$req->request_number} ({$req->request_type}, {$req->priority}) submitted" . ($req->location_name ? " at {$req->location_name}" : '.'),
                'actor' => $req->requester_name ?: 'Anonymous Citizen',
                'timestamp' => $req->created_at?->toIso8601String(),
            ];
        }

        foreach (VolunteerAssignment::with(['volunteer', 'emergencyRequest', 'assignedByUser'])->orderByDesc('id')->limit($sourceLimit(20))->get() as $a) {
            $target = $a->emergencyRequest?->request_number ?? 'Relief Camp #' . $a->shelter_id;
            $items[] = [
                'id' => 'assign-' . $a->id,
                'category' => 'assignment',
                'action' => 'volunteer_assignment',
                'summary' => "Volunteer {$a->volunteer?->name} assignment to {$target}: {$a->status}.",
                'actor' => $a->assignedByUser?->name ?? 'Dispatcher',
                'timestamp' => ($a->assigned_at ?? $a->created_at)?->toIso8601String(),
            ];
        }

        foreach (DisasterEvent::orderByDesc('updated_at')->limit($sourceLimit(10))->get() as $evt) {
            $items[] = [
                'id' => 'evt-' . $evt->id,
                'category' => 'disaster',
                'action' => 'disaster_event',
                'summary' => "Disaster '{$evt->title}' ({$evt->type}, {$evt->severity}) is {$evt->status}.",
                'actor' => 'Disaster Command',
                'timestamp' => ($evt->updated_at ?? $evt->created_at)?->toIso8601String(),
            ];
        }

        foreach (Organization::orderByDesc('updated_at')->limit($sourceLimit(10))->get() as $org) {
            $items[] = [
                'id' => 'org-' . $org->id,
                'category' => 'organization',
                'action' => 'organization_record',
                'summary' => "Organization '{$org->name}' ({$org->type}) status: {$org->status}.",
                'actor' => 'Platform Registry',
                'timestamp' => ($org->updated_at ?? $org->created_at)?->toIso8601String(),
            ];
        }

        usort($items, function ($a, $b) {
            $ta = $a['timestamp'] ? Carbon::parse($a['timestamp'])->getTimestamp() : 0;
            $tb = $b['timestamp'] ? Carbon::parse($b['timestamp'])->getTimestamp() : 0;

            return $tb <=> $ta;
        });

        return array_slice($items, 0, $limit);
    }
}
