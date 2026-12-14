<?php

namespace App\Http\Controllers;

use App\Http\Requests\CampAdmin\AssignCampVolunteerRequest;
use App\Http\Requests\Management\NearbyVolunteersRequest;
use App\Http\Requests\Organization\ApproveSupplyRequest;
use App\Http\Requests\Organization\AssignVolunteerCampRequest;
use App\Http\Requests\Organization\ReassignCampAdminRequest;
use App\Http\Requests\Organization\RejectSupplyRequest;
use App\Http\Requests\Organization\StoreCampAdminRequest;
use App\Http\Requests\Organization\StoreOrgCampRequest;
use App\Http\Requests\Organization\StoreOrgVolunteerRequest;
use App\Http\Requests\Organization\UpdateOrgCampRequest;
use App\Http\Requests\Organization\UpdateOrgProfileRequest;
use App\Http\Requests\Organization\UpdateOrgSosStatusRequest;
use App\Models\CampInventory;
use App\Models\DisasterEvent;
use App\Models\Organization;
use App\Models\Shelter;
use App\Models\Resource;
use App\Models\SupplyRequest;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerActivityReport;
use App\Models\VolunteerAssignment;
use App\Models\VolunteerAttendance;
use App\Models\Distribution;
use App\Models\EmergencyRequest;
use App\Services\EmergencyAlertService;
use App\Services\InventoryReservationService;
use App\Services\NearbyVolunteerService;
use App\Services\SimulationScenarioService;
use App\Services\SupplyRequestService;
use App\Services\VolunteerDispatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class OrganizationController extends Controller
{
    /**
     * List all organizations.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Organization::query();

        if ($request->has('type')) {
            $query->where('type', $request->query('type'));
        }

        if ($request->has('area')) {
            $query->where('area', 'like', '%' . $request->query('area') . '%');
        }

        $organizations = $query->withCount(['shelters', 'resources'])->orderBy('name')->get();

        return response()->json($organizations);
    }

    /**
     * Get a single organization with its shelters and resources.
     */
    public function show(int $id): JsonResponse
    {
        $organization = Organization::with(['shelters', 'resources'])->findOrFail($id);

        return response()->json($organization);
    }

    /**
     * Register a new organization.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:200',
            'type' => 'required|in:ngo,hospital,government,rescue_agency',
            'registration_number' => 'required|string|max:100|unique:organizations,registration_number',
            'email' => 'required|email|max:150|unique:organizations,email',
            'phone' => 'required|string|max:30',
            'area' => 'required|string|max:100',
            'description' => 'nullable|string|max:1000',
        ]);

        $validated['status'] = 'active';

        $organization = Organization::create($validated);

        return response()->json([
            'message' => 'Organization registered successfully.',
            'data' => $organization,
        ], 201);
    }

    /**
     * Update organization details.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $organization = Organization::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:200',
            'type' => 'sometimes|required|in:ngo,hospital,government,rescue_agency',
            'phone' => 'sometimes|required|string|max:30',
            'area' => 'sometimes|required|string|max:100',
            'status' => 'sometimes|required|in:active,pending_verification,suspended',
            'description' => 'nullable|string|max:1000',
        ]);

        $organization->update($validated);

        return response()->json([
            'message' => 'Organization updated successfully.',
            'data' => $organization,
        ]);
    }

    /**
     * Resolve the organization context from the authenticated user.
     */
    private function resolveOrganization(Request $request): Organization
    {
        $user = $request->user();

        if (!$user) {
            abort(401, 'Unauthenticated.');
        }

        if (!$user->isAdmin() && !$user->isOrganization()) {
            abort(403, 'Organization or Administrator access required.');
        }

        if ($user->isAdmin() && $request->filled('organization_id')) {
            return Organization::findOrFail((int) $request->query('organization_id'));
        }

        if (!$user->organization_id) {
            abort(403, 'User is not linked to any active organization.');
        }

        return Organization::findOrFail($user->organization_id);
    }

    /**
     * Main Organization Dashboard Endpoint.
     * Computes all 8 metrics, inventory, camps, volunteers, distributions, and recent activities.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $orgId = (int) $org->id;

        // 1. Shelters managed by this organization
        $shelters = Shelter::where('organization_id', $orgId)->get();
        $sheltersById = $shelters->keyBy('shelter_id');
        $shelterIds = $shelters->pluck('shelter_id')->toArray();

        // 2. Resources owned by this organization
        $resources = Resource::where('organization_id', $orgId)->get();
        $resourcesById = $resources->keyBy('resource_id');
        $resourceIds = $resources->pluck('resource_id')->toArray();

        // 3. Emergency Requests linked to this organization
        $requestsQuery = EmergencyRequest::query()->where(function ($q) use ($orgId, $shelterIds) {
            $q->where('organization_id', $orgId);
            if (!empty($shelterIds)) {
                $q->orWhereIn('shelter_id', $shelterIds);
            }
        });
        $allRequests = $requestsQuery->orderByDesc('created_at')->get();

        // 4. Volunteers in organization's operating area OR assigned to this organization
        $volunteers = Volunteer::with(['user:id,email,is_active'])
            ->where(function ($q) use ($orgId, $org) {
                $q->where('organization_id', $orgId);
                if (!empty($org->area)) {
                    $q->orWhere('assigned_area', 'like', '%' . trim($org->area) . '%');
                }
            })
            ->get();
        $volunteersById = $volunteers->keyBy('volunteer_id');

        foreach ($volunteers as $vol) {
            if ($vol->shelter_id && $sheltersById->has($vol->shelter_id)) {
                $vol->setRelation('shelter', $sheltersById->get($vol->shelter_id));
            } elseif ($vol->shelter_id) {
                $vol->loadMissing('shelter');
            }
            if ($vol->preferred_shelter_id && $sheltersById->has($vol->preferred_shelter_id)) {
                $vol->setRelation('preferredShelter', $sheltersById->get($vol->preferred_shelter_id));
            } elseif ($vol->preferred_shelter_id) {
                $vol->loadMissing('preferredShelter');
            }
        }

        // 5. Distributions linked to this organization (attach already-loaded resources & volunteers without extra queries)
        $distributionsQuery = Distribution::query()->where(function ($q) use ($orgId, $resourceIds) {
            $q->where('organization_id', $orgId);
            if (!empty($resourceIds)) {
                $q->orWhereIn('resource_id', $resourceIds);
            }
        });
        $allDistributions = $distributionsQuery->orderByDesc('distributed_at')->get();
        foreach ($allDistributions as $dist) {
            if ($dist->resource_id && $resourcesById->has($dist->resource_id)) {
                $dist->setRelation('resource', $resourcesById->get($dist->resource_id));
            }
            if ($dist->distributed_by_volunteer_id && $volunteersById->has($dist->distributed_by_volunteer_id)) {
                $dist->setRelation('volunteer', $volunteersById->get($dist->distributed_by_volunteer_id));
            }
        }

        // 6. Disaster Events linked to organization's SOS requests or operating area
        $eventIds = $allRequests->pluck('disaster_event_id')->filter()->unique()->values()->toArray();
        $disasterEvents = DisasterEvent::query()
            ->where(function ($q) use ($eventIds, $org) {
                if (!empty($eventIds)) {
                    $q->whereIn('id', $eventIds);
                }
                if (!empty($org->area)) {
                    $method = empty($eventIds) ? 'where' : 'orWhere';
                    $q->{$method}('location_name', 'like', '%' . trim($org->area) . '%');
                }
                if (empty($eventIds) && empty($org->area)) {
                    $q->whereRaw('1 = 0');
                }
            })
            ->get();

        $shelterRequests = $allRequests->filter(function ($req) {
            $type = (string) ($req->request_type ?? '');

            return stripos($type, 'shelter') !== false
                || in_array($type, ['shelter_expansion', 'new_shelter_request'], true);
        })->values();

        $shelterSummary = $this->buildShelterSummary($shelters);
        $recentActivities = $this->buildRecentActivities($allRequests, $allDistributions, $volunteers);

        $pendingSupplyRequestsCount = 0;
        $campInventories = collect();
        if (!empty($shelterIds)) {
            try {
                $pendingSupplyRequestsCount = SupplyRequest::whereIn('shelter_id', $shelterIds)
                    ->whereRaw('UPPER(status) = ?', [SupplyRequestService::STATUS_PENDING_REVIEW])
                    ->count();
            } catch (\Illuminate\Database\QueryException) {
                $pendingSupplyRequestsCount = 0;
            }
            try {
                $campInventories = CampInventory::with(['resource:resource_id,item_name,category,unit', 'shelter:shelter_id,shelter_name,area'])
                    ->whereIn('shelter_id', $shelterIds)
                    ->orderBy('shelter_id')
                    ->get()
                    ->map(fn (CampInventory $inv) => [
                        'id' => $inv->id,
                        'shelter_id' => (int) $inv->shelter_id,
                        'shelter_name' => $inv->shelter?->shelter_name,
                        'area' => $inv->shelter?->area,
                        'resource_id' => (int) $inv->resource_id,
                        'item_name' => $inv->resource?->item_name ?? ('Resource #' . $inv->resource_id),
                        'category' => $inv->resource?->category,
                        'unit' => $inv->resource?->unit,
                        'quantity' => (int) $inv->quantity,
                    ])
                    ->values();
            } catch (\Illuminate\Database\QueryException) {
                $campInventories = collect();
            }
        }

        $totalCampAdmins = User::whereIn('role', ['camp_head', 'camp_admin'])
            ->where(function ($q) use ($orgId) {
                $q->whereHas('shelter', fn ($sq) => $sq->where('organization_id', $orgId))
                    ->orWhere(fn ($sq) => $sq->where('organization_id', $orgId)->whereNull('shelter_id'));
            })
            ->count();

        $sosOnlyRequests = $allRequests->filter(function ($req) {
            $type = strtolower((string) ($req->request_type ?? ''));
            return ! in_array($type, ['shelter_expansion', 'new_shelter_request'], true)
                && ! str_contains($type, 'shelter');
        });
        $activeSosRequestsCount = $sosOnlyRequests->filter(
            fn ($req) => ! in_array(strtolower((string) $req->status), ['resolved', 'fulfilled', 'completed', 'rejected', 'cancelled'], true)
        )->count();
        $sosIds = $sosOnlyRequests->pluck('id')->all();
        $activeRescueAssignmentsCount = 0;
        if ($sosIds !== []) {
            try {
                $activeRescueAssignmentsCount = VolunteerAssignment::whereIn('emergency_request_id', $sosIds)
                    ->where('assignment_type', 'emergency_request')
                    ->whereIn('status', ['assigned', 'accepted', 'in_progress'])
                    ->count();
            } catch (\Illuminate\Database\QueryException) {
                $activeRescueAssignmentsCount = 0;
            }
        }

        return response()->json([
            'organization' => [
                'id' => $org->id,
                'name' => $org->name,
                'type' => $org->type,
                'email' => $org->email,
                'phone' => $org->phone,
                'area' => $org->area,
                'description' => $org->description,
                'registration_number' => $org->registration_number,
                'status' => $org->status,
            ],
            'statistics' => array_merge(
                $this->buildMainStatistics($allRequests, $allDistributions, $volunteers, $resources),
                [
                    'total_relief_camps' => $shelters->count(),
                    'total_camp_admins' => $totalCampAdmins,
                    'total_volunteers' => $volunteers->count(),
                    'available_volunteers' => $volunteers->where('is_available', true)->where('assignment_status', 'available')->count(),
                    'active_sos_requests' => $activeSosRequestsCount,
                    'active_rescue_assignments' => $activeRescueAssignmentsCount,
                    'pending_supply_requests' => $pendingSupplyRequestsCount,
                ]
            ),
            'inventory' => $this->buildInventorySummary($resources),
            'camp_inventories' => $campInventories,
            'volunteers' => $this->buildVolunteerSummary($volunteers),
            'camps_and_shelters' => $shelterSummary,
            'shelters' => $shelterSummary,
            'shelter_requests' => $shelterRequests,
            'distributions' => $this->buildDistributionSummary($allDistributions),
            'emergency_requests' => $allRequests,
            'recent_activities' => $recentActivities,
            'recent_activity' => $recentActivities,
            'map_data' => $this->buildMapData($shelters, $resources, $allRequests, $disasterEvents, $volunteers),
        ]);
    }

    /**
     * Build strictly scoped, PII-sanitized map data using only verified database coordinates.
     */
    private function buildMapData($shelters, $resources, $requests, $disasterEvents, $volunteers): array
    {
        $shelterIds = $shelters->pluck('shelter_id')->map(fn ($id) => (int) $id)->all();
        $campShelterIds = [];

        if (!empty($shelterIds)) {
            try {
                $campShelterIds = array_merge(
                    $campShelterIds,
                    DB::table('camp_inventories')->whereIn('shelter_id', $shelterIds)->pluck('shelter_id')->all()
                );
            } catch (\Illuminate\Database\QueryException) {
                // Skip if camp_inventories table has not been migrated in an isolated test schema
            }
            try {
                $campShelterIds = array_merge(
                    $campShelterIds,
                    DB::table('camp_daily_reports')->whereIn('shelter_id', $shelterIds)->pluck('shelter_id')->all()
                );
            } catch (\Illuminate\Database\QueryException) {
                // Skip optional camp_daily_reports lookup when table is absent
            }
        }
        $campShelterIdMap = array_flip(array_map('intval', array_unique($campShelterIds)));

        $camps = [];
        $generalShelters = [];
        $shelterCoordsById = [];

        foreach ($shelters as $s) {
            $sid = (int) $s->shelter_id;
            $lat = is_numeric($s->latitude) ? (float) $s->latitude : null;
            $lng = is_numeric($s->longitude) ? (float) $s->longitude : null;
            $cap = is_numeric($s->capacity) ? (int) $s->capacity : null;
            $occ = is_numeric($s->current_occupancy) ? (int) $s->current_occupancy : null;
            $avail = ($cap !== null && $occ !== null) ? max(0, $cap - $occ) : null;
            $rawStatus = $s->status ?? null;
            $activityStatus = $rawStatus !== null
                ? (strtoupper((string) $rawStatus) === 'CLOSED' ? 'Inactive' : 'Active')
                : null;

            if ($lat !== null && $lng !== null) {
                $shelterCoordsById[$sid] = [
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'shelter_name' => $s->shelter_name,
                ];
            }

            $isCamp = isset($campShelterIdMap[$sid])
                || preg_match('/\b(camp|evacuation center)\b/i', (string) $s->shelter_name) === 1;

            if ($isCamp) {
                $camps[] = [
                    'shelter_id' => $sid,
                    'simulation_code' => $s->simulation_code,
                    'is_simulation' => (bool) ($s->is_simulation ?? false),
                    'camp_name' => $s->shelter_name,
                    'location' => $s->area,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'current_occupancy' => $occ,
                    'total_capacity' => $cap,
                    'available_capacity' => $avail,
                    'status' => $rawStatus,
                    'activity_status' => $activityStatus,
                ];
            } else {
                $generalShelters[] = [
                    'shelter_id' => $sid,
                    'simulation_code' => $s->simulation_code,
                    'is_simulation' => (bool) ($s->is_simulation ?? false),
                    'shelter_name' => $s->shelter_name,
                    'area' => $s->area,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'capacity' => $cap,
                    'current_occupancy' => $occ,
                    'available_capacity' => $avail,
                    'status' => $rawStatus,
                ];
            }
        }

        $eventCoordsById = [];
        $mappedEvents = [];
        foreach ($disasterEvents as $ev) {
            $eid = (int) $ev->id;
            $lat = is_numeric($ev->latitude) ? (float) $ev->latitude : null;
            $lng = is_numeric($ev->longitude) ? (float) $ev->longitude : null;
            if ($lat !== null && $lng !== null) {
                $eventCoordsById[$eid] = ['latitude' => $lat, 'longitude' => $lng];
            }
            $mappedEvents[] = [
                'id' => $eid,
                'title' => $ev->title,
                'type' => $ev->type,
                'severity' => $ev->severity,
                'status' => $ev->status,
                'location_name' => $ev->location_name,
                'latitude' => $lat,
                'longitude' => $lng,
                'radius_km' => is_numeric($ev->radius_km) ? (float) $ev->radius_km : null,
                'affected_population' => is_numeric($ev->affected_population) ? (int) $ev->affected_population : null,
            ];
        }

        $mappedRequests = [];
        foreach ($requests as $req) {
            $sid = !empty($req->shelter_id) ? (int) $req->shelter_id : null;
            $eid = !empty($req->disaster_event_id) ? (int) $req->disaster_event_id : null;
            $lat = null;
            $lng = null;
            $coordSource = null;

            if (is_numeric($req->latitude) && is_numeric($req->longitude)) {
                $lat = (float) $req->latitude;
                $lng = (float) $req->longitude;
                $coordSource = 'gps';
            } elseif ($sid !== null && isset($shelterCoordsById[$sid])) {
                $lat = $shelterCoordsById[$sid]['latitude'];
                $lng = $shelterCoordsById[$sid]['longitude'];
                $coordSource = 'shelter';
            } elseif ($eid !== null && isset($eventCoordsById[$eid])) {
                $lat = $eventCoordsById[$eid]['latitude'];
                $lng = $eventCoordsById[$eid]['longitude'];
                $coordSource = 'disaster_event';
            }

            $mappedRequests[] = [
                'id' => (int) $req->id,
                'request_number' => $req->request_number,
                'simulation_code' => $req->simulation_code,
                'is_simulation' => (bool) ($req->is_simulation ?? false),
                'request_type' => $req->request_type,
                'emergency_type' => $req->emergency_type ?? $req->request_type,
                'required_resources' => $req->required_resources ?? [],
                'location_name' => $req->location_name,
                'people_affected' => is_numeric($req->people_affected) ? (int) $req->people_affected : null,
                'priority' => $req->priority,
                'status' => $req->status,
                'shelter_id' => $sid,
                'disaster_event_id' => $eid,
                'latitude' => $lat,
                'longitude' => $lng,
                'coordinate_source' => $coordSource,
            ];
        }

        $mappedResources = [];
        foreach ($resources as $res) {
            $mappedResources[] = [
                'resource_id' => (int) $res->resource_id,
                'item_name' => $res->item_name,
                'category' => $res->category,
                'quantity_available' => is_numeric($res->quantity_available) ? (int) $res->quantity_available : null,
                'unit' => $res->unit,
                'warehouse_location' => $res->warehouse_location,
                'latitude' => null,
                'longitude' => null,
            ];
        }

        $mappedVolunteers = [];
        foreach ($volunteers as $vol) {
            $sid = !empty($vol->shelter_id) ? (int) $vol->shelter_id : null;
            $coords = ($sid !== null && isset($shelterCoordsById[$sid])) ? $shelterCoordsById[$sid] : null;
            $hasLiveGps = is_numeric($vol->current_latitude) && is_numeric($vol->current_longitude);
            $mappedVolunteers[] = [
                'volunteer_id' => (int) $vol->volunteer_id,
                'volunteer_code' => $vol->volunteer_code ?? ('VOL-' . $vol->volunteer_id),
                'is_simulation' => (bool) ($vol->is_simulation ?? false),
                'name' => $vol->name,
                'skills' => $vol->skills,
                'assigned_area' => $vol->assigned_area,
                'shelter_id' => $sid,
                'shelter_name' => $coords['shelter_name'] ?? null,
                'is_available' => (bool) $vol->is_available,
                'assignment_status' => $vol->assignment_status,
                'current_activity' => $vol->current_activity,
                'latitude' => $hasLiveGps ? (float) $vol->current_latitude : ($coords['latitude'] ?? null),
                'longitude' => $hasLiveGps ? (float) $vol->current_longitude : ($coords['longitude'] ?? null),
                'coordinate_source' => $hasLiveGps ? 'live_gps' : ($coords ? 'assigned_shelter' : null),
            ];
        }

        return [
            'camps' => $camps,
            'shelters' => $generalShelters,
            'resources' => $mappedResources,
            'disaster_events' => $mappedEvents,
            'sos_requests' => $mappedRequests,
            'volunteers' => $mappedVolunteers,
        ];
    }

    private function buildMainStatistics($requests, $distributions, $volunteers, $resources): array
    {
        $approvedRequests = $requests->where('status', 'approved')->count();
        $inProgressDist = $distributions->where('delivery_status', 'in_progress')->count();
        $onDutyVols = $volunteers->where('assignment_status', 'on_duty')->count();

        return [
            'total_emergency_requests' => $requests->count(),
            'pending_requests' => $requests->where('status', 'pending')->count(),
            'active_operations' => $approvedRequests + $inProgressDist + $onDutyVols,
            'completed_requests' => $requests->where('status', 'fulfilled')->count(),
            'available_resources' => (int) $resources->sum('quantity_available'),
            'total_resources_distributed' => (int) $distributions->sum('quantity_distributed'),
            'active_volunteers' => $volunteers->filter(fn($v) => $v->is_available || in_array($v->assignment_status, ['assigned', 'on_duty']))->count(),
            'total_people_assisted' => (int) $requests->where('status', 'fulfilled')->sum('people_affected') + $distributions->where('delivery_status', 'completed')->count(),
        ];
    }

    private function buildInventorySummary($resources): array
    {
        $match = fn($r, $k) => stripos($r->item_name, $k) !== false || stripos($r->category, $k) !== false;
        $lowStock = $resources->filter(fn($r) => $r->quantity_available > 0 && $r->quantity_available < 100)->values();
        $outOfStock = $resources->filter(fn($r) => $r->quantity_available <= 0)->values();

        return [
            'food_packets' => (int) $resources->filter(fn($r) => $match($r, 'food'))->sum('quantity_available'),
            'water_bottles' => (int) $resources->filter(fn($r) => $match($r, 'water'))->sum('quantity_available'),
            'first_aid_kits' => (int) $resources->filter(fn($r) => $match($r, 'first aid'))->sum('quantity_available'),
            'medicine_kits' => (int) $resources->filter(fn($r) => $match($r, 'medicine') || $match($r, 'medical'))->sum('quantity_available'),
            'blankets' => (int) $resources->filter(fn($r) => $match($r, 'blanket') || $match($r, 'bedding'))->sum('quantity_available'),
            'total_available_stock' => (int) $resources->sum('quantity_available'),
            'low_stock_count' => $lowStock->count(),
            'out_of_stock_count' => $outOfStock->count(),
            'low_stock_items' => $lowStock,
            'out_of_stock_items' => $outOfStock,
            'recently_received' => $resources->sortByDesc('last_updated')->take(5)->values(),
            'all_items' => $resources,
        ];
    }

    private function buildVolunteerSummary($volunteers): array
    {
        return [
            'total' => $volunteers->count(),
            'available' => $volunteers->where('is_available', true)->where('assignment_status', 'available')->count(),
            'assigned' => $volunteers->where('assignment_status', 'assigned')->count(),
            'on_duty' => $volunteers->where('assignment_status', 'on_duty')->count(),
            'roster' => $volunteers,
        ];
    }

    private function buildShelterSummary($shelters): array
    {
        $cap = (int) $shelters->sum('capacity');
        $occ = (int) $shelters->sum('current_occupancy');

        return [
            'total_camps' => $shelters->count(),
            'total_capacity' => $cap,
            'current_occupancy' => $occ,
            'available_spaces' => max(0, $cap - $occ),
            'full_camps' => $shelters->filter(fn($s) => $s->status === 'FULL' || $s->current_occupancy >= $s->capacity)->count(),
            'shelters' => $shelters,
        ];
    }

    private function buildDistributionSummary($distributions): array
    {
        $match = fn($d, $k) => $d->resource && (stripos($d->resource->item_name, $k) !== false || stripos($d->resource->category, $k) !== false);

        return [
            'total_distributions' => $distributions->count(),
            'pending_deliveries' => $distributions->where('delivery_status', 'pending')->count(),
            'in_progress_deliveries' => $distributions->where('delivery_status', 'in_progress')->count(),
            'completed_deliveries' => $distributions->where('delivery_status', 'completed')->count(),
            'food_packets_delivered' => (int) $distributions->filter(fn($d) => $match($d, 'food'))->sum('quantity_distributed'),
            'water_bottles_delivered' => (int) $distributions->filter(fn($d) => $match($d, 'water'))->sum('quantity_distributed'),
            'medicine_kits_delivered' => (int) $distributions->filter(fn($d) => $match($d, 'medicine') || $match($d, 'medical'))->sum('quantity_distributed'),
            'recent_ledger' => $distributions->take(8)->values(),
        ];
    }

    private function buildRecentActivities($requests, $distributions, $volunteers): array
    {
        $acts = collect();

        foreach ($requests->take(4) as $req) {
            $acts->push([
                'id' => 'REQ-' . $req->id,
                'type' => 'emergency_request',
                'title' => 'Emergency Request: ' . $req->request_type,
                'description' => "Ticket {$req->request_number} by {$req->requester_name} ({$req->people_affected} affected in {$req->location_name})",
                'status' => $req->status,
                'timestamp' => $req->created_at ? $req->created_at->toIso8601String() : now()->toIso8601String(),
            ]);
        }

        foreach ($distributions->take(4) as $dist) {
            $name = $dist->resource ? $dist->resource->item_name : 'Relief Aid';
            $acts->push([
                'id' => 'DIST-' . $dist->distribution_id,
                'type' => 'distribution',
                'title' => "Dispatched {$dist->quantity_distributed} {$name}",
                'description' => "Request ref: {$dist->request_id}. Status: {$dist->delivery_status}",
                'status' => $dist->delivery_status,
                'timestamp' => $dist->distributed_at ? date('c', strtotime($dist->distributed_at)) : now()->toIso8601String(),
            ]);
        }

        foreach ($volunteers->whereNotNull('current_activity')->take(3) as $vol) {
            $acts->push([
                'id' => 'VOL-' . $vol->volunteer_id,
                'type' => 'volunteer',
                'title' => "Volunteer Task: {$vol->name}",
                'description' => $vol->current_activity,
                'status' => $vol->assignment_status,
                'timestamp' => now()->toIso8601String(),
            ]);
        }

        return $acts->sortByDesc('timestamp')->values()->take(8)->all();
    }

    /**
     * Assign a volunteer to a relief activity.
     */
    public function assignVolunteer(Request $request, int $id): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $volunteer = Volunteer::findOrFail($id);

        if ($volunteer->organization_id === null || (int) $volunteer->organization_id !== (int) $org->id) {
            return response()->json(['message' => 'This volunteer belongs to a different organization.'], 403);
        }

        $validated = $request->validate([
            'activity' => 'required|string|max:255',
            'status' => 'required|in:assigned,on_duty,completed,available',
        ]);

        $volunteer->update([
            'current_activity' => $validated['status'] === 'available' ? null : $validated['activity'],
            'assignment_status' => $validated['status'],
            'is_available' => $validated['status'] === 'available',
            'organization_id' => $org->id,
        ]);

        return response()->json([
            'message' => "Volunteer {$volunteer->name} assignment updated successfully.",
            'volunteer' => $volunteer,
        ]);
    }

    /**
     * Store new resource belonging to the organization.
     */
    public function storeResource(Request $request): JsonResponse
    {
        $org = $this->resolveOrganization($request);

        $validated = $request->validate([
            'item_name' => 'required|string|max:100',
            'category' => 'required|string|max:50',
            'quantity_available' => 'required|integer|min:0',
            'unit' => 'nullable|string|max:20',
            'warehouse_location' => 'required|string|max:100',
        ]);

        $validated['organization_id'] = $org->id;
        $validated['last_updated'] = now();

        $resource = Resource::create($validated);

        return response()->json([
            'message' => 'Resource registered to organization inventory.',
            'data' => $resource,
        ], 201);
    }

    /**
     * Update resource stock belonging to this organization.
     */
    public function updateResource(Request $request, int $id): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $resource = Resource::where('organization_id', $org->id)->findOrFail($id);

        $validated = $request->validate([
            'quantity_available' => 'required|integer|min:0',
            'warehouse_location' => 'sometimes|nullable|string|max:100',
        ]);

        $validated['last_updated'] = now();
        $resource->update($validated);

        return response()->json([
            'message' => "Stock for {$resource->item_name} updated to {$resource->quantity_available} {$resource->unit}.",
            'data' => $resource,
        ]);
    }

    /**
     * Get shelters belonging to the logged-in user's organization.
     */
    public function myShelters(Request $request): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $shelters = Shelter::where('organization_id', $org->id)->get();

        return response()->json($shelters);
    }

    /**
     * Get warehouse resources belonging to the logged-in user's organization.
     */
    public function myResources(Request $request): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $resources = Resource::where('organization_id', $org->id)->get();

        return response()->json($resources);
    }

    /**
     * Inspect detailed camp information, assigned camp admins, volunteers, inventory, and recent SOS/attendance.
     */
    public function campDetail(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || (!$user->isAdmin() && !$user->isOrganization())) {
            return response()->json(['message' => 'Organization or Administrator access required.'], 403);
        }

        $org = $this->resolveOrganization($request);
        $camp = Shelter::with(['campAdmins:id,name,email,role,shelter_id,is_active', 'organization:id,name'])
            ->where('shelter_id', $id)
            ->first();

        if (!$camp) {
            return response()->json(['message' => 'Camp or shelter not found.'], 404);
        }

        if ((int) $camp->organization_id !== (int) $org->id) {
            return response()->json(['message' => 'You do not have access to this relief camp.'], 403);
        }

        $assignedIds = VolunteerAssignment::where('shelter_id', $camp->shelter_id)
            ->where('assignment_type', 'relief_camp')
            ->whereIn('status', ['assigned', 'accepted', 'in_progress'])
            ->pluck('volunteer_id')
            ->all();

        $campVolunteers = Volunteer::where(function ($q) use ($camp, $assignedIds) {
            $q->where('shelter_id', $camp->shelter_id);
            if (!empty($assignedIds)) {
                $q->orWhereIn('volunteer_id', $assignedIds);
            }
        })
            ->orderBy('name')
            ->get()
            ->map(fn (Volunteer $v) => [
                'volunteer_id' => $v->volunteer_id,
                'volunteer_code' => $v->volunteer_code ?? ('VOL-' . $v->volunteer_id),
                'name' => $v->name,
                'phone' => $v->phone,
                'skills' => $v->skills,
                'is_available' => (bool) $v->is_available,
                'assignment_status' => $v->assignment_status,
                'current_activity' => $v->current_activity,
            ])
            ->values();

        $inventories = CampInventory::with('resource:resource_id,item_name,category,unit')
            ->where('shelter_id', $camp->shelter_id)
            ->get()
            ->map(fn (CampInventory $inv) => [
                'id' => $inv->id,
                'resource_id' => $inv->resource_id,
                'item_name' => $inv->resource?->item_name ?? ('Resource #' . $inv->resource_id),
                'category' => $inv->resource?->category,
                'unit' => $inv->resource?->unit,
                'quantity' => (int) $inv->quantity,
            ])
            ->values();

        $recentAttendance = VolunteerAttendance::with('volunteer:volunteer_id,name,volunteer_code')
            ->where('shelter_id', $camp->shelter_id)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (VolunteerAttendance $att) => [
                'id' => $att->id,
                'volunteer_id' => $att->volunteer_id,
                'volunteer_name' => $att->volunteer?->name,
                'volunteer_code' => $att->volunteer?->volunteer_code ?? ('VOL-' . $att->volunteer_id),
                'status' => $att->status,
                'check_in_at' => $att->check_in_at?->toIso8601String(),
                'duty_started_at' => $att->duty_started_at?->toIso8601String(),
                'check_out_at' => $att->check_out_at?->toIso8601String(),
            ])
            ->values();

        $recentSos = EmergencyRequest::where('shelter_id', $camp->shelter_id)
            ->whereNotIn('request_type', ['shelter_expansion', 'new_shelter_request'])
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'request_number', 'emergency_type', 'request_type', 'priority', 'status', 'location_name', 'people_affected', 'created_at'])
            ->values();

        $cap = max(1, (int) $camp->capacity);
        $occ = (int) $camp->current_occupancy;

        return response()->json([
            'camp' => [
                'shelter_id' => $camp->shelter_id,
                'shelter_name' => $camp->shelter_name,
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
                'organization_name' => $camp->organization?->name,
                'created_at' => $this->formatIsoTimestamp($camp->created_at),
            ],
            'camp_admins' => $camp->campAdmins->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
                'is_active' => $u->is_active !== false,
            ])->values(),
            'volunteers' => $campVolunteers,
            'inventories' => $inventories,
            'recent_attendance' => $recentAttendance,
            'recent_sos' => $recentSos,
        ]);
    }

    /**
     * Inspect detailed volunteer profile, linked camp, GPS status, assignments, attendance, and field reports.
     */
    public function volunteerDetail(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || (!$user->isAdmin() && !$user->isOrganization())) {
            return response()->json(['message' => 'Organization or Administrator access required.'], 403);
        }

        $org = $this->resolveOrganization($request);
        $volunteer = Volunteer::with(['user:id,email,is_active', 'organization:id,name', 'shelter:shelter_id,shelter_name,area,status'])
            ->find($id);

        if (!$volunteer) {
            return response()->json(['message' => 'Volunteer not found.'], 404);
        }

        if (!$this->volunteerBelongsToOrg($volunteer, $org)) {
            return response()->json(['message' => 'You do not have access to this volunteer record.'], 403);
        }

        $assignments = VolunteerAssignment::with(['emergencyRequest:id,request_number,request_type,priority,status,location_name', 'shelter:shelter_id,shelter_name,area'])
            ->where('volunteer_id', $volunteer->volunteer_id)
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(fn (VolunteerAssignment $a) => [
                'id' => $a->id,
                'assignment_type' => $a->assignment_type,
                'status' => $a->status,
                'notes' => $a->notes,
                'assigned_at' => $a->assigned_at?->toIso8601String(),
                'completed_at' => $a->completed_at?->toIso8601String(),
                'emergency_request' => $a->emergencyRequest ? [
                    'id' => $a->emergencyRequest->id,
                    'request_number' => $a->emergencyRequest->request_number,
                    'priority' => $a->emergencyRequest->priority,
                    'status' => $a->emergencyRequest->status,
                    'location_name' => $a->emergencyRequest->location_name,
                ] : null,
                'shelter' => $a->shelter ? [
                    'shelter_id' => $a->shelter->shelter_id,
                    'shelter_name' => $a->shelter->shelter_name,
                    'area' => $a->shelter->area,
                ] : null,
            ])
            ->values();

        $attendances = VolunteerAttendance::with('shelter:shelter_id,shelter_name,area')
            ->where('volunteer_id', $volunteer->volunteer_id)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (VolunteerAttendance $att) => [
                'id' => $att->id,
                'shelter_id' => $att->shelter_id,
                'camp_name' => $att->shelter?->shelter_name,
                'status' => $att->status,
                'check_in_at' => $att->check_in_at?->toIso8601String(),
                'duty_started_at' => $att->duty_started_at?->toIso8601String(),
                'check_out_at' => $att->check_out_at?->toIso8601String(),
                'duty_duration_minutes' => $att->duty_duration_minutes,
            ])
            ->values();

        $reports = VolunteerActivityReport::with(['emergencyRequest:id,request_number', 'shelter:shelter_id,shelter_name'])
            ->where('volunteer_id', $volunteer->volunteer_id)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (VolunteerActivityReport $rep) => [
                'id' => $rep->id,
                'summary' => $rep->summary,
                'people_assisted' => (int) ($rep->people_assisted ?? 0),
                'resources_used' => $rep->resources_used,
                'request_number' => $rep->emergencyRequest?->request_number,
                'camp_name' => $rep->shelter?->shelter_name,
                'reported_at' => $this->formatIsoTimestamp($rep->reported_at),
            ])
            ->values();

        return response()->json([
            'volunteer' => [
                'volunteer_id' => $volunteer->volunteer_id,
                'volunteer_code' => $volunteer->volunteer_code ?? ('VOL-' . $volunteer->volunteer_id),
                'name' => $volunteer->name,
                'email' => $volunteer->user?->email,
                'is_account_active' => $volunteer->user ? $volunteer->user->is_active !== false : true,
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
                'organization_name' => $volunteer->organization?->name,
                'preferred_shelter_id' => $volunteer->preferred_shelter_id !== null ? (int) $volunteer->preferred_shelter_id : null,
                'preferred_shelter' => $volunteer->preferredShelter ? [
                    'shelter_id' => $volunteer->preferredShelter->shelter_id,
                    'shelter_name' => $volunteer->preferredShelter->shelter_name,
                    'area' => $volunteer->preferredShelter->area,
                ] : null,
                'shelter' => $volunteer->shelter ? [
                    'shelter_id' => $volunteer->shelter->shelter_id,
                    'shelter_name' => $volunteer->shelter->shelter_name,
                    'area' => $volunteer->shelter->area,
                    'status' => $volunteer->shelter->status,
                ] : null,
                'created_at' => $this->formatIsoTimestamp($volunteer->created_at),
            ],
            'assignments' => $assignments,
            'attendances' => $attendances,
            'activity_reports' => $reports,
        ]);
    }

    private function formatIsoTimestamp(mixed $ts): ?string
    {
        if (! $ts) {
            return null;
        }

        if ($ts instanceof \DateTimeInterface) {
            return $ts->format(DATE_ATOM);
        }

        try {
            return \Illuminate\Support\Carbon::parse((string) $ts)->toIso8601String();
        } catch (\Throwable) {
            return (string) $ts;
        }
    }

    /**
     * Update camp/shelter occupancy and status.
     */
    public function updateShelterOccupancy(Request $request, int $id): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $shelter = Shelter::where('organization_id', $org->id)->findOrFail($id);

        $validated = $request->validate([
            'current_occupancy' => 'required|integer|min:0|max:' . $shelter->capacity,
        ]);

        $newOcc = $validated['current_occupancy'];
        $newStatus = ($newOcc >= $shelter->capacity) ? 'FULL' : ($shelter->status === 'FULL' ? 'OPEN' : $shelter->status);

        $shelter->update([
            'current_occupancy' => $newOcc,
            'status' => $newStatus,
        ]);

        return response()->json([
            'message' => "Shelter occupancy updated to {$newOcc} / {$shelter->capacity}.",
            'shelter' => $shelter,
        ]);
    }

    /**
     * Store new distribution dispatch.
     */
    public function storeDistribution(Request $request): JsonResponse
    {
        $org = $this->resolveOrganization($request);

        $validated = $request->validate([
            'request_id' => 'required|string|max:50',
            'resource_id' => 'required|integer|exists:resources,resource_id',
            'quantity_distributed' => 'required|integer|min:1',
            'distributed_by_volunteer_id' => 'nullable|integer|exists:volunteers,volunteer_id',
            'delivery_status' => 'required|in:pending,in_progress,completed',
            'notes' => 'nullable|string|max:500',
        ]);

        $resource = Resource::findOrFail((int) $validated['resource_id']);
        if ((int) $resource->organization_id !== (int) $org->id) {
            return response()->json(['message' => 'Resource does not belong to your organization.'], 403);
        }

        if (! empty($validated['distributed_by_volunteer_id'])) {
            $volunteer = Volunteer::find((int) $validated['distributed_by_volunteer_id']);
            if (! $volunteer || (int) ($volunteer->organization_id ?? 0) !== (int) $org->id) {
                return response()->json(['message' => 'Volunteer does not belong to your organization.'], 403);
            }
        }

        $validated['organization_id'] = $org->id;
        $validated['distributed_at'] = now();

        try {
            $distribution = DB::transaction(function () use ($validated) {
                if ($validated['delivery_status'] === 'completed') {
                    $resource = Resource::where('resource_id', $validated['resource_id'])
                        ->lockForUpdate()
                        ->firstOrFail();

                    $alreadyCompleted = Distribution::where('organization_id', $validated['organization_id'])
                        ->where('request_id', $validated['request_id'])
                        ->where('resource_id', $validated['resource_id'])
                        ->where('delivery_status', 'completed')
                        ->lockForUpdate()
                        ->exists();

                    if ($alreadyCompleted) {
                        throw new \RuntimeException('Duplicate completed distribution detected for this request and resource.');
                    }

                    if ((int) $validated['quantity_distributed'] > (int) $resource->quantity_available) {
                        throw new \InvalidArgumentException(
                            "Insufficient organization stock ({$resource->quantity_available} {$resource->unit} available)."
                        );
                    }

                    $resource->quantity_available = max(0, (int) $resource->quantity_available - (int) $validated['quantity_distributed']);
                    $resource->last_updated = now();
                    $resource->save();
                }

                return Distribution::create($validated);
            });
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Distribution dispatch logged successfully.',
            'distribution' => $distribution,
        ], 201);
    }

    /**
     * Request a new shelter designation or shelter capacity expansion from Central Administration.
     */
    public function storeShelterRequest(Request $request): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $user = $request->user();

        $validated = $request->validate([
            'request_type' => 'nullable|in:shelter_expansion,new_shelter_request',
            'shelter_id' => 'nullable|integer|exists:shelters,shelter_id',
            'shelter_name' => 'nullable|string|max:150',
            'requested_capacity' => 'required|integer|min:1|max:50000',
            'area' => 'nullable|string|max:255',
            'reason' => 'nullable|string|max:2000',
            'contact_person' => 'nullable|string|max:255',
            'contact_phone' => 'nullable|string|max:30',
        ]);

        $type = $validated['request_type'] ?? 'shelter_expansion';
        $shelterName = trim((string) ($validated['shelter_name'] ?? 'Evacuation Shelter'));
        $requestedCap = (int) $validated['requested_capacity'];
        $area = trim((string) ($validated['area'] ?? ($org->area ?? 'Coastal Sector')));
        $reason = trim((string) ($validated['reason'] ?? 'Shelter capacity expansion requested for incoming evacuees.'));
        $contact = trim((string) ($validated['contact_person'] ?? ($user?->name ?? $org->name)));
        $phone = trim((string) ($validated['contact_phone'] ?? ($org->phone ?? '')));

        $title = $type === 'new_shelter_request'
            ? "New Shelter Designation Request: {$shelterName}"
            : "Shelter Capacity Expansion: {$shelterName} (+{$requestedCap} spaces)";

        $disasterId = DisasterEvent::query()->orderBy('id')->value('id');

        $emergencyRequest = EmergencyRequest::create([
            'request_number' => 'REQ-' . now()->format('Y') . '-' . Str::upper(Str::random(4)),
            'disaster_event_id' => $disasterId,
            'request_type' => $title,
            'description' => $reason,
            'location_name' => $area,
            'shelter_id' => $validated['shelter_id'] ?? null,
            'people_affected' => $requestedCap,
            'priority' => 'high',
            'requester_name' => $contact,
            'requester_phone' => $phone !== '' ? $phone : null,
            'status' => 'pending_approval',
            'organization_id' => $org->id,
        ]);

        return response()->json([
            'message' => 'Shelter request submitted to Central Administration for review.',
            'request' => $emergencyRequest,
            'data' => $emergencyRequest,
        ], 201);
    }

    /**
     * List camp supply requests belonging strictly to the authenticated Organization Admin's camps.
     */
    public function supplyRequests(Request $request, SupplyRequestService $supplyService): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $status = $request->filled('status') ? (string) $request->query('status') : null;
        $shelterId = $request->filled('shelter_id') ? (int) $request->query('shelter_id') : null;

        $payload = $supplyService->listForOrganization($org, $status, $shelterId);

        return response()->json([
            'organization' => [
                'id' => $org->id,
                'name' => $org->name,
            ],
            'summary' => $payload['summary'],
            'supply_requests' => $payload['supply_requests'],
        ]);
    }

    /**
     * View details of a single camp supply request owned by the authenticated Organization Admin.
     */
    public function showSupplyRequest(Request $request, int $id, SupplyRequestService $supplyService): JsonResponse
    {
        $sr = SupplyRequest::with(['shelter', 'items.resource', 'requester', 'reviewer'])->find($id);
        if (! $sr) {
            return response()->json(['message' => 'Supply request not found.'], 404);
        }

        if (! Gate::forUser($request->user())->allows('view', $sr)) {
            return response()->json(['message' => 'This supply request does not belong to your organization.'], 403);
        }

        return response()->json([
            'supply_request' => $supplyService->formatSupplyRequest($sr),
        ]);
    }

    /**
     * Approve a PENDING_REVIEW camp supply request for the authenticated Organization Admin.
     */
    public function approveSupplyRequest(
        ApproveSupplyRequest $request,
        int $id,
        SupplyRequestService $supplyService
    ): JsonResponse {
        $sr = SupplyRequest::with(['shelter', 'items.resource'])->find($id);
        if (! $sr) {
            return response()->json(['message' => 'Supply request not found.'], 404);
        }

        if (! Gate::forUser($request->user())->allows('approve', $sr)) {
            return response()->json(['message' => 'This supply request does not belong to your organization.'], 403);
        }

        try {
            $updated = $supplyService->approve(
                $sr,
                $request->user(),
                $request->validated('items', []) ?? []
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => "Supply request #{$updated->id} approved and ready for fulfillment.",
            'supply_request' => $supplyService->formatSupplyRequest($updated),
        ]);
    }

    /**
     * Reject a PENDING_REVIEW camp supply request with an audit reason.
     */
    public function rejectSupplyRequest(
        RejectSupplyRequest $request,
        int $id,
        SupplyRequestService $supplyService
    ): JsonResponse {
        $sr = SupplyRequest::with(['shelter', 'items.resource'])->find($id);
        if (! $sr) {
            return response()->json(['message' => 'Supply request not found.'], 404);
        }

        if (! Gate::forUser($request->user())->allows('reject', $sr)) {
            return response()->json(['message' => 'This supply request does not belong to your organization.'], 403);
        }

        try {
            $updated = $supplyService->reject(
                $sr,
                $request->user(),
                (string) $request->validated('rejection_reason')
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => "Supply request #{$updated->id} rejected.",
            'supply_request' => $supplyService->formatSupplyRequest($updated),
        ]);
    }

    /**
     * Fulfill an APPROVED camp supply request atomically and increment camp_inventories.
     */
    public function fulfillSupplyRequest(
        Request $request,
        int $id,
        SupplyRequestService $supplyService
    ): JsonResponse {
        $sr = SupplyRequest::with(['shelter', 'items.resource'])->find($id);
        if (! $sr) {
            return response()->json(['message' => 'Supply request not found.'], 404);
        }

        if (! Gate::forUser($request->user())->allows('fulfill', $sr)) {
            return response()->json(['message' => 'This supply request does not belong to your organization.'], 403);
        }

        try {
            $updated = $supplyService->fulfill($sr, $request->user());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => "Supply request #{$updated->id} fulfilled and camp inventory updated.",
            'supply_request' => $supplyService->formatSupplyRequest($updated),
        ]);
    }

    /**
     * List relief camps owned strictly by the authenticated Organization Admin with assigned Camp Admins.
     */
    public function camps(Request $request): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $shelters = Shelter::with(['campAdmins:id,name,email,role,is_active,organization_id,shelter_id,created_at'])
            ->where('organization_id', $org->id)
            ->orderBy('shelter_id')
            ->get();

        $shelterIds = $shelters->pluck('shelter_id')->all();
        $sosCounts = $shelterIds !== []
            ? EmergencyRequest::whereIn('shelter_id', $shelterIds)
                ->whereNotIn('request_type', ['shelter_expansion', 'new_shelter_request'])
                ->whereNotIn('status', ['resolved', 'fulfilled', 'completed', 'rejected', 'cancelled'])
                ->select('shelter_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('shelter_id')
                ->pluck('cnt', 'shelter_id')
            : collect();

        $volCounts = $shelterIds !== []
            ? Volunteer::whereIn('shelter_id', $shelterIds)
                ->select('shelter_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('shelter_id')
                ->pluck('cnt', 'shelter_id')
            : collect();

        $formatted = $shelters->map(fn (Shelter $s) => $this->formatOrgCampPayload(
            $s,
            (int) ($sosCounts[$s->shelter_id] ?? 0),
            (int) ($volCounts[$s->shelter_id] ?? 0)
        ))->values();

        return response()->json([
            'organization' => ['id' => $org->id, 'name' => $org->name],
            'camps' => $formatted,
        ]);
    }

    /**
     * Create a new relief camp owned by the authenticated Organization Admin.
     */
    public function storeCamp(StoreOrgCampRequest $request): JsonResponse
    {
        $org = $this->resolveOrganization($request);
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
            'organization_id' => $org->id,
        ]);

        return response()->json([
            'message' => "Relief camp '{$camp->shelter_name}' created successfully.",
            'camp' => $this->formatOrgCampPayload($camp->fresh('campAdmins'), 0, 0),
        ], 201);
    }

    /**
     * Update an organization-owned relief camp (strictly enforcing ShelterPolicy ownership).
     */
    public function updateCamp(UpdateOrgCampRequest $request, int $id): JsonResponse
    {
        $shelter = Shelter::with('campAdmins')->where('shelter_id', $id)->first();
        if (! $shelter) {
            return response()->json(['message' => 'Relief camp not found.'], 404);
        }

        if (! Gate::forUser($request->user())->allows('update', $shelter)) {
            return response()->json(['message' => 'This relief camp does not belong to your organization.'], 403);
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

        $nextStatus = $validated['status'] ?? $shelter->status;
        if (! isset($validated['status']) && $shelter->status !== 'CLOSED') {
            $nextStatus = $effectiveOccupancy >= $effectiveCapacity ? 'FULL' : 'OPEN';
        }

        $updates = $validated;
        $updates['status'] = $nextStatus;
        unset($updates['organization_id']);
        $shelter->update($updates);

        return response()->json([
            'message' => "Relief camp '{$shelter->shelter_name}' updated.",
            'camp' => $this->formatOrgCampPayload($shelter->fresh('campAdmins')),
        ]);
    }

    /**
     * List Camp Admin (camp_head / camp_admin) accounts assigned to camps owned by this organization.
     */
    public function campAdmins(Request $request): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $orgId = (int) $org->id;

        $admins = User::with('shelter:shelter_id,shelter_name,area,organization_id')
            ->whereIn('role', ['camp_head', 'camp_admin'])
            ->where(function ($q) use ($orgId) {
                $q->whereHas('shelter', fn ($sq) => $sq->where('organization_id', $orgId))
                    ->orWhere(fn ($sq) => $sq->where('organization_id', $orgId)->whereNull('shelter_id'));
            })
            ->orderBy('shelter_id')
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => $this->formatOrgCampAdminPayload($u))
            ->values();

        $camps = Shelter::where('organization_id', $orgId)
            ->orderBy('shelter_id')
            ->get(['shelter_id', 'shelter_name', 'area', 'status', 'capacity', 'current_occupancy']);

        return response()->json([
            'organization' => ['id' => $org->id, 'name' => $org->name],
            'camp_admins' => $admins,
            'camps' => $camps,
        ]);
    }

    /**
     * Create an independent Camp Admin account strictly bound to an organization-owned camp.
     */
    public function storeCampAdmin(StoreCampAdminRequest $request): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $validated = $request->validated();

        $shelter = Shelter::where('shelter_id', (int) $validated['shelter_id'])->first();
        if (! $shelter) {
            return response()->json(['message' => 'Relief camp not found.'], 404);
        }

        if (! Gate::forUser($request->user())->allows('assignCampAdmin', $shelter)) {
            return response()->json(['message' => 'You can only assign Camp Admins to relief camps owned by your organization.'], 403);
        }

        $campAdmin = User::create([
            'name' => trim((string) $validated['name']),
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => $validated['role'] ?? 'camp_admin',
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
            'organization_id' => $org->id,
            'shelter_id' => $shelter->shelter_id,
        ]);

        return response()->json([
            'message' => "Camp Admin '{$campAdmin->name}' created and assigned to {$shelter->shelter_name}.",
            'camp_admin' => $this->formatOrgCampAdminPayload($campAdmin->fresh('shelter')),
        ], 201);
    }

    /**
     * Assign or reassign an organization-owned Camp Admin account to an organization-owned camp.
     */
    public function assignCampAdminShelter(ReassignCampAdminRequest $request, int $id): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $target = User::with('shelter')->find($id);

        if (! $target) {
            return response()->json(['message' => 'Camp Admin account not found.'], 404);
        }

        if (! $target->isCampAdmin()) {
            return response()->json(['message' => 'Target user is not a Camp Admin account.'], 422);
        }

        if (! $this->campAdminBelongsToOrg($target, (int) $org->id)) {
            return response()->json(['message' => 'This Camp Admin account does not belong to your organization.'], 403);
        }

        $shelter = Shelter::where('shelter_id', (int) $request->validated('shelter_id'))->first();
        if (! $shelter) {
            return response()->json(['message' => 'Relief camp not found.'], 404);
        }

        if (! Gate::forUser($request->user())->allows('assignCampAdmin', $shelter)) {
            return response()->json(['message' => 'You can only assign Camp Admins to relief camps owned by your organization.'], 403);
        }

        $target->update([
            'shelter_id' => $shelter->shelter_id,
            'organization_id' => $org->id,
        ]);

        return response()->json([
            'message' => "Assigned {$target->name} to {$shelter->shelter_name}.",
            'camp_admin' => $this->formatOrgCampAdminPayload($target->fresh('shelter')),
        ]);
    }

    /**
     * Activate or deactivate an organization-owned Camp Admin account (revoking active tokens on deactivation).
     */
    public function updateCampAdminStatus(Request $request, int $id): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $target = User::with('shelter')->find($id);

        if (! $target) {
            return response()->json(['message' => 'Camp Admin account not found.'], 404);
        }

        if (! $target->isCampAdmin()) {
            return response()->json(['message' => 'Target user is not a Camp Admin account.'], 422);
        }

        if (! $this->campAdminBelongsToOrg($target, (int) $org->id)) {
            return response()->json(['message' => 'This Camp Admin account does not belong to your organization.'], 403);
        }

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $target->update(['is_active' => (bool) $validated['is_active']]);
        if (! $validated['is_active']) {
            $target->tokens()->delete();
        }

        $state = $validated['is_active'] ? 'activated' : 'deactivated';

        return response()->json([
            'message' => "Camp Admin '{$target->name}' {$state}.",
            'camp_admin' => $this->formatOrgCampAdminPayload($target->fresh('shelter')),
        ]);
    }

    private function campAdminBelongsToOrg(User $target, int $orgId): bool
    {
        if ($target->shelter_id !== null) {
            return (int) ($target->shelter?->organization_id ?? 0) === $orgId;
        }

        return (int) ($target->organization_id ?? 0) === $orgId;
    }

    private function formatOrgCampPayload(Shelter $s, int $activeSosCount = 0, int $volunteersCount = 0): array
    {
        $cap = max(1, (int) $s->capacity);
        $occ = (int) $s->current_occupancy;

        return [
            'shelter_id' => (int) $s->shelter_id,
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
            'organization_id' => $s->organization_id !== null ? (int) $s->organization_id : null,
            'active_sos_count' => $activeSosCount,
            'volunteers_count' => $volunteersCount,
            'camp_admins' => $s->campAdmins->map(fn (User $ca) => [
                'id' => (int) $ca->id,
                'name' => $ca->name,
                'email' => $ca->email,
                'role' => $ca->role,
                'is_active' => $ca->is_active !== false,
            ])->values()->all(),
        ];
    }

    private function formatOrgCampAdminPayload(User $u): array
    {
        return [
            'id' => (int) $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $u->role,
            'is_active' => $u->is_active !== false,
            'organization_id' => $u->organization_id !== null ? (int) $u->organization_id : null,
            'shelter_id' => $u->shelter_id !== null ? (int) $u->shelter_id : null,
            'shelter_name' => $u->shelter?->shelter_name,
            'shelter_area' => $u->shelter?->area,
            'created_at' => $u->created_at?->toIso8601String(),
        ];
    }

    /**
     * Scoped SOS emergency requests for the authenticated Organization Admin.
     */
    public function sosRequests(Request $request, VolunteerDispatchService $dispatchService): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $orgId = (int) $org->id;

        $requests = EmergencyRequest::with(['shelter', 'assignedVolunteer', 'assignments.volunteer', 'assignments.assignedByUser'])
            ->where(function ($q) use ($orgId) {
                $q->where('organization_id', $orgId)
                    ->orWhereHas('shelter', fn ($sq) => $sq->where('organization_id', $orgId));
            })
            ->whereNotIn('request_type', ['shelter_expansion', 'new_shelter_request'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (EmergencyRequest $r) => $this->formatOrgSosPayload($r, $dispatchService))
            ->values();

        return response()->json([
            'organization' => ['id' => $org->id, 'name' => $org->name],
            'sos_requests' => $requests,
        ]);
    }

    /**
     * Update the lifecycle status of an organization-owned SOS request.
     */
    public function updateSosStatus(
        UpdateOrgSosStatusRequest $request,
        int $id,
        EmergencyAlertService $alertService,
        InventoryReservationService $reservationService,
        VolunteerDispatchService $dispatchService
    ): JsonResponse {
        $org = $this->resolveOrganization($request);
        $sos = EmergencyRequest::with(['shelter', 'assignments.volunteer'])->find($id);

        if (! $sos || in_array($sos->request_type, ['shelter_expansion', 'new_shelter_request'], true)) {
            return response()->json(['message' => 'Emergency SOS request not found.'], 404);
        }

        $sosOrgId = (int) ($sos->organization_id ?? $sos->shelter?->organization_id ?? 0);
        if ($sosOrgId !== (int) $org->id) {
            return response()->json(['message' => 'This SOS request belongs to another organization.'], 403);
        }

        $validated = $request->validated();
        $targetStatus = strtolower(trim((string) $validated['status']));
        $note = isset($validated['note']) && trim((string) $validated['note']) !== ''
            ? trim((string) $validated['note'])
            : null;
        $actor = $request->user();

        try {
            $updated = DB::transaction(function () use ($sos, $targetStatus, $note, $actor, $org, $alertService, $reservationService) {
                $result = $targetStatus === 'cancelled'
                    ? $alertService->cancelAlert($sos, (int) $actor->id, $note ?? "Cancelled by Organization Admin ({$org->name}).")
                    : $alertService->transitionStatus($sos, $targetStatus, (int) $actor->id, $note ?? "Status updated to {$targetStatus} by Organization Admin ({$org->name}).");

                if (in_array($targetStatus, ['cancelled', 'rejected', 'resolved'], true)) {
                    $activeAssignments = VolunteerAssignment::with('volunteer')
                        ->where('emergency_request_id', $sos->id)
                        ->where('assignment_type', 'emergency_request')
                        ->whereIn('status', ['assigned', 'accepted', 'in_progress'])
                        ->lockForUpdate()
                        ->get();

                    foreach ($activeAssignments as $assignment) {
                        if ($targetStatus === 'resolved') {
                            $reservationService->commitForAssignment($assignment, $actor, "SOS {$sos->request_number} marked resolved by Organization Admin");
                            $assignment->update([
                                'status' => 'completed',
                                'completed_at' => now(),
                            ]);
                        } else {
                            $reservationService->releaseForAssignment($assignment, $actor, "SOS {$sos->request_number} marked {$targetStatus} by Organization Admin");
                            $assignment->update([
                                'status' => 'cancelled',
                                'completed_at' => now(),
                                'rejection_reason' => $note ?? "SOS {$targetStatus} by Organization Admin.",
                            ]);
                        }

                        $vol = $assignment->volunteer;
                        if ($vol) {
                            $stillBusy = VolunteerAssignment::where('volunteer_id', $vol->volunteer_id)
                                ->where('assignment_type', 'emergency_request')
                                ->whereIn('status', ['assigned', 'accepted', 'in_progress'])
                                ->exists();
                            if (! $stillBusy) {
                                $vol->update([
                                    'is_available' => true,
                                    'assignment_status' => 'available',
                                    'current_activity' => null,
                                ]);
                            }
                        }
                    }
                }

                return $result->fresh(['shelter', 'assignedVolunteer', 'assignments.volunteer', 'assignments.assignedByUser']);
            });
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => "SOS request {$updated->request_number} updated to {$updated->status}.",
            'sos_request' => $this->formatOrgSosPayload($updated, $dispatchService),
        ]);
    }

    /**
     * Format an EmergencyRequest consistently for Organization SOS & Rescue Coordination endpoints.
     *
     * @return array<string, mixed>
     */
    private function formatOrgSosPayload(EmergencyRequest $r, VolunteerDispatchService $dispatchService): array
    {
        $normalizedStatus = strtolower(trim((string) $r->status));
        $isTerminal = in_array($normalizedStatus, ['resolved', 'fulfilled', 'completed', 'rejected', 'cancelled'], true);
        $isResolved = in_array($normalizedStatus, ['resolved', 'fulfilled', 'completed'], true);

        $emergencyAssignments = $r->assignments
            ->where('assignment_type', 'emergency_request')
            ->sortByDesc('id');

        $activeAssignments = ! $isTerminal
            ? $emergencyAssignments->whereIn('status', ['assigned', 'accepted', 'in_progress'])
            : collect();

        return [
            'id' => $r->id,
            'tracking_code' => $r->request_number,
            'simulation_code' => $r->simulation_code,
            'is_simulation' => (bool) ($r->is_simulation ?? false),
            'emergency_type' => $r->emergency_type ?? $r->request_type,
            'description' => $r->description,
            'location_name' => $r->location_name,
            'latitude' => $r->latitude !== null ? (float) $r->latitude : null,
            'longitude' => $r->longitude !== null ? (float) $r->longitude : null,
            'people_affected' => (int) ($r->people_affected ?? 1),
            'priority' => $r->priority,
            'status' => $r->status,
            'is_terminal' => $isTerminal,
            'is_resolved' => $isResolved,
            'required_resources' => $r->required_resources ?? [],
            'shelter_id' => $r->shelter_id,
            'camp_name' => $r->shelter?->shelter_name,
            'camp_code' => $r->shelter?->simulation_code,
            'assigned_volunteers' => $activeAssignments
                ->map(fn ($a) => [
                    'assignment_id' => $a->id,
                    'volunteer_id' => $a->volunteer_id,
                    'volunteer_code' => $a->volunteer?->volunteer_code ?? ('VOL-' . $a->volunteer_id),
                    'name' => $a->volunteer?->name,
                    'assistance_category' => $a->assistance_category,
                    'status' => $a->status,
                ])->values()->all(),
            'assignment_history' => $emergencyAssignments
                ->map(fn ($a) => [
                    'id' => $a->id,
                    'volunteer_id' => $a->volunteer_id,
                    'volunteer_code' => $a->volunteer?->volunteer_code ?? ('VOL-' . $a->volunteer_id),
                    'volunteer_name' => $a->volunteer?->name,
                    'volunteer_phone' => $a->volunteer?->phone,
                    'assistance_category' => $a->assistance_category,
                    'status' => $a->status,
                    'notes' => $a->notes,
                    'rejection_reason' => $a->rejection_reason,
                    'assigned_by_name' => $a->assignedByUser?->name,
                    'assigned_at' => $a->assigned_at?->toIso8601String(),
                    'responded_at' => $a->responded_at?->toIso8601String(),
                    'completed_at' => $a->completed_at?->toIso8601String(),
                ])->values()->all(),
            'assistance_fulfillment' => $dispatchService->computeAssistanceFulfillment($r),
            'created_at' => $r->created_at?->toIso8601String(),
            'updated_at' => $r->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Identify eligible nearby volunteers for an SOS owned by the Organization Admin.
     */
    public function nearbyVolunteersForSos(
        NearbyVolunteersRequest $request,
        int $id,
        NearbyVolunteerService $nearbyService
    ): JsonResponse {
        $org = $this->resolveOrganization($request);
        $sos = EmergencyRequest::with('shelter')->find($id);
        if (! $sos) {
            return response()->json(['message' => 'Emergency SOS request not found.'], 404);
        }

        $sosOrgId = (int) ($sos->organization_id ?? $sos->shelter?->organization_id ?? 0);
        if ($sosOrgId !== (int) $org->id) {
            return response()->json(['message' => 'This SOS request belongs to another organization.'], 403);
        }

        try {
            $result = $nearbyService->findNearbyForSos($sos, $request->user(), $request->nearbyOptions());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    /**
     * Organization Admin approves and assigns an org-owned volunteer (supporting multi-volunteer assistance categories).
     */
    public function assignVolunteerToSos(
        AssignCampVolunteerRequest $request,
        int $id,
        VolunteerDispatchService $dispatchService
    ): JsonResponse {
        $org = $this->resolveOrganization($request);
        $sos = EmergencyRequest::with(['shelter', 'assignments.volunteer'])->find($id);
        if (! $sos) {
            return response()->json(['message' => 'Emergency SOS request not found.'], 404);
        }

        $sosOrgId = (int) ($sos->organization_id ?? $sos->shelter?->organization_id ?? 0);
        if ($sosOrgId !== (int) $org->id) {
            return response()->json(['message' => 'This SOS request belongs to another organization.'], 403);
        }

        $validated = $request->validated();
        $volunteer = Volunteer::with('user')->find((int) $validated['volunteer_id']);
        if (! $volunteer) {
            return response()->json(['message' => 'Volunteer not found.'], 404);
        }

        if ($volunteer->organization_id === null || (int) $volunteer->organization_id !== (int) $org->id) {
            return response()->json(['message' => 'This volunteer belongs to another organization.'], 403);
        }

        if ($volunteer->user && $volunteer->user->is_active === false) {
            return response()->json(['message' => 'Selected volunteer is currently unavailable.'], 422);
        }

        $activeVolStatus = strtolower(trim((string) ($volunteer->assignment_status ?? 'available')));
        if (! (bool) $volunteer->is_available && ! in_array($activeVolStatus, ['assigned', 'accepted', 'in_progress'], true)) {
            return response()->json(['message' => 'Selected volunteer is currently unavailable.'], 422);
        }

        try {
            $assignment = $dispatchService->assignVolunteerToEmergency(
                $volunteer,
                $sos,
                $request->user(),
                isset($validated['notes']) && trim((string) $validated['notes']) !== ''
                    ? trim((string) $validated['notes'])
                    : "Dispatched by Organization Admin ({$org->name}).",
                $sos->shelter,
                $validated['assistance_category'] ?? null
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        $fresh = $sos->fresh(['shelter', 'assignments.volunteer']);

        return response()->json([
            'message' => "Volunteer {$volunteer->name} dispatched for {$fresh->request_number}.",
            'assignment' => $dispatchService->formatAssignment($assignment),
            'assistance_fulfillment' => $dispatchService->computeAssistanceFulfillment($fresh),
        ], 201);
    }

    /**
     * Role-scoped Bengaluru Eastern Corridor simulation data for Organization Admin.
     */
    public function bengaluruSimulation(Request $request, SimulationScenarioService $simulationService): JsonResponse
    {
        return response()->json($simulationService->buildSimulationSnapshot($request->user()));
    }

    /**
     * Register a new volunteer strictly under the authenticated Organization Admin's organization.
     */
    public function storeVolunteer(StoreOrgVolunteerRequest $request): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $validated = $request->validated();

        $shelterId = $validated['shelter_id'] ?? null;
        if ($shelterId !== null) {
            $shelter = Shelter::where('shelter_id', (int) $shelterId)->first();
            if (! $shelter || (int) $shelter->organization_id !== (int) $org->id) {
                return response()->json(['message' => 'You can only assign volunteers to camps owned by your organization.'], 403);
            }
        }

        $preferredShelterId = $validated['preferred_shelter_id'] ?? null;
        if ($preferredShelterId !== null) {
            $pref = Shelter::where('shelter_id', (int) $preferredShelterId)->first();
            if (! $pref || (int) $pref->organization_id !== (int) $org->id) {
                return response()->json(['message' => 'Preferred camp must belong to your organization.'], 403);
            }
        }

        $volunteer = DB::transaction(function () use ($validated, $org, $shelterId, $preferredShelterId) {
            $user = User::create([
                'name' => trim((string) $validated['name']),
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => 'volunteer',
                'is_active' => true,
                'organization_id' => $org->id,
                'shelter_id' => $shelterId,
            ]);

            $volunteer = Volunteer::create([
                'user_id' => $user->id,
                'name' => trim((string) $validated['name']),
                'phone' => trim((string) $validated['phone']),
                'skills' => isset($validated['skills']) ? trim((string) $validated['skills']) : null,
                'assigned_area' => isset($validated['assigned_area']) ? trim((string) $validated['assigned_area']) : ($org->area ?? null),
                'experience_years' => (int) ($validated['experience_years'] ?? 0),
                'organization_id' => $org->id,
                'shelter_id' => $shelterId,
                'preferred_shelter_id' => $preferredShelterId,
                'is_available' => array_key_exists('is_available', $validated) ? (bool) $validated['is_available'] : true,
                'assignment_status' => 'available',
                'created_at' => now(),
            ]);

            $volunteer->volunteer_code = 'VOL-' . now()->format('Y') . '-' . str_pad((string) $volunteer->volunteer_id, 4, '0', STR_PAD_LEFT);
            $volunteer->save();
            $user->update(['volunteer_id' => $volunteer->volunteer_id]);

            return $volunteer->fresh(['user:id,email,is_active', 'shelter', 'preferredShelter']);
        });

        return response()->json([
            'message' => "Volunteer '{$volunteer->name}' ({$volunteer->volunteer_code}) registered successfully.",
            'volunteer' => $volunteer,
        ], 201);
    }

    /**
     * Approve or update a volunteer's camp assignment, synchronizing users.shelter_id and volunteers.shelter_id.
     */
    public function assignVolunteerCamp(AssignVolunteerCampRequest $request, int $id): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $volunteer = Volunteer::with(['user', 'shelter', 'preferredShelter'])->find($id);

        if (! $volunteer) {
            return response()->json(['message' => 'Volunteer not found.'], 404);
        }

        if (! $this->volunteerBelongsToOrg($volunteer, $org)) {
            return response()->json(['message' => 'This volunteer belongs to another organization.'], 403);
        }

        $validated = $request->validated();
        $shelterId = $validated['shelter_id'] ?? null;
        $shelter = null;
        if ($shelterId !== null) {
            $shelter = Shelter::where('shelter_id', (int) $shelterId)->first();
            if (! $shelter || (int) $shelter->organization_id !== (int) $org->id) {
                return response()->json(['message' => 'You can only assign volunteers to relief camps owned by your organization.'], 403);
            }
        }

        $preferredShelterId = array_key_exists('preferred_shelter_id', $validated)
            ? $validated['preferred_shelter_id']
            : $volunteer->preferred_shelter_id;
        if ($preferredShelterId !== null) {
            $pref = Shelter::where('shelter_id', (int) $preferredShelterId)->first();
            if (! $pref || (int) $pref->organization_id !== (int) $org->id) {
                return response()->json(['message' => 'Preferred camp must belong to your organization.'], 403);
            }
        }

        DB::transaction(function () use ($volunteer, $org, $shelterId, $preferredShelterId) {
            // Camp placement preserves emergency availability status (architecture rule).
            $volunteer->update([
                'organization_id' => $org->id,
                'shelter_id' => $shelterId,
                'preferred_shelter_id' => $preferredShelterId,
            ]);

            if ($volunteer->user) {
                $volunteer->user->update([
                    'organization_id' => $org->id,
                    'shelter_id' => $shelterId,
                ]);
            }
        });

        $fresh = $volunteer->fresh(['user:id,email,is_active', 'shelter', 'preferredShelter']);

        return response()->json([
            'message' => $shelter
                ? "Assigned {$fresh->name} to {$shelter->shelter_name}."
                : "Updated camp assignment for {$fresh->name}.",
            'volunteer' => $fresh,
        ]);
    }

    /**
     * Organization-level analytics and operational reports strictly scoped to the authenticated organization.
     */
    public function reports(Request $request): JsonResponse
    {
        $org = $this->resolveOrganization($request);
        $orgId = (int) $org->id;

        $shelters = Shelter::where('organization_id', $orgId)->orderBy('shelter_name')->get();
        $shelterIds = $shelters->pluck('shelter_id')->all();

        $sosRequests = EmergencyRequest::with(['shelter:shelter_id,shelter_name', 'assignments.volunteer:volunteer_id,name,volunteer_code'])
            ->where(function ($q) use ($orgId, $shelterIds) {
                $q->where('organization_id', $orgId);
                if ($shelterIds !== []) {
                    $q->orWhereIn('shelter_id', $shelterIds);
                }
            })
            ->whereNotIn('request_type', ['shelter_expansion', 'new_shelter_request'])
            ->orderByDesc('id')
            ->get();

        $sosIds = $sosRequests->pluck('id')->all();
        $assignments = $sosIds !== []
            ? VolunteerAssignment::with(['volunteer:volunteer_id,name,volunteer_code', 'emergencyRequest:id,request_number,emergency_type,location_name,priority,status'])
                ->whereIn('emergency_request_id', $sosIds)
                ->orderByDesc('id')
                ->get()
            : collect();

        $volunteers = Volunteer::where('organization_id', $orgId)->get();
        $volunteerIds = $volunteers->pluck('volunteer_id')->all();
        $attendanceCount = $volunteerIds !== [] ? VolunteerAttendance::whereIn('volunteer_id', $volunteerIds)->count() : 0;
        $activityReportsCount = $volunteerIds !== [] ? VolunteerActivityReport::whereIn('volunteer_id', $volunteerIds)->count() : 0;

        $resources = Resource::where('organization_id', $orgId)->get();
        $resourceIds = $resources->pluck('resource_id')->all();
        $distributions = Distribution::with('resource:resource_id,item_name,category,unit')
            ->where(function ($q) use ($orgId, $resourceIds) {
                $q->where('organization_id', $orgId);
                if ($resourceIds !== []) {
                    $q->orWhereIn('resource_id', $resourceIds);
                }
            })
            ->orderByDesc('distributed_at')
            ->get();

        $supplyRequests = $shelterIds !== []
            ? SupplyRequest::whereIn('shelter_id', $shelterIds)->get()
            : collect();

        $completedStatuses = ['resolved', 'fulfilled', 'completed'];
        $completedSos = $sosRequests->filter(
            fn (EmergencyRequest $r) => in_array(strtolower((string) $r->status), $completedStatuses, true)
        );

        return response()->json([
            'organization' => ['id' => $org->id, 'name' => $org->name, 'area' => $org->area],
            'camp_occupancy' => $shelters->map(function (Shelter $s) {
                $cap = max(1, (int) $s->capacity);
                $occ = (int) $s->current_occupancy;

                return [
                    'shelter_id' => (int) $s->shelter_id,
                    'shelter_name' => $s->shelter_name,
                    'area' => $s->area,
                    'capacity' => (int) $s->capacity,
                    'current_occupancy' => $occ,
                    'available_capacity' => max(0, (int) $s->capacity - $occ),
                    'occupancy_percent' => min(100, (int) round(($occ / $cap) * 100)),
                    'status' => $s->status,
                ];
            })->values(),
            'sos_response' => [
                'total' => $sosRequests->count(),
                'pending' => $sosRequests->filter(fn ($r) => strtolower((string) $r->status) === 'pending')->count(),
                'active' => $sosRequests->filter(fn ($r) => in_array(strtolower((string) $r->status), ['processing', 'assigned', 'accepted', 'in_progress'], true))->count(),
                'completed' => $completedSos->count(),
                'by_priority' => $sosRequests->groupBy(fn ($r) => strtolower((string) ($r->priority ?? 'medium')))
                    ->map(fn ($items, $priority) => ['priority' => $priority, 'count' => $items->count()])
                    ->values(),
            ],
            'volunteer_activity' => [
                'total_volunteers' => $volunteers->count(),
                'available_volunteers' => $volunteers->where('is_available', true)->count(),
                'total_assignments' => $assignments->count(),
                'completed_assignments' => $assignments->where('status', 'completed')->count(),
                'attendance_records' => $attendanceCount,
                'field_reports' => $activityReportsCount,
                'by_status' => $assignments->groupBy('status')
                    ->map(fn ($items, $status) => ['status' => $status, 'count' => $items->count()])
                    ->values(),
            ],
            'resource_distribution' => [
                'total_stock_units' => (int) $resources->sum('quantity_available'),
                'total_distributions' => $distributions->count(),
                'total_units_distributed' => (int) $distributions->sum('quantity_distributed'),
                'by_category' => $resources->groupBy('category')
                    ->map(fn ($items, $cat) => ['category' => $cat ?: 'General', 'available_units' => (int) $items->sum('quantity_available')])
                    ->values(),
            ],
            'supply_requests_summary' => [
                'total' => $supplyRequests->count(),
                'pending_review' => $supplyRequests->filter(fn ($r) => strtoupper((string) $r->status) === SupplyRequestService::STATUS_PENDING_REVIEW)->count(),
                'approved' => $supplyRequests->filter(fn ($r) => strtoupper((string) $r->status) === SupplyRequestService::STATUS_APPROVED)->count(),
                'fulfilled' => $supplyRequests->filter(fn ($r) => strtoupper((string) $r->status) === SupplyRequestService::STATUS_FULFILLED)->count(),
                'rejected' => $supplyRequests->filter(fn ($r) => strtoupper((string) $r->status) === SupplyRequestService::STATUS_REJECTED)->count(),
            ],
            'completed_rescue_operations' => [
                'total_completed' => $completedSos->count(),
                'records' => $completedSos->take(15)->map(fn (EmergencyRequest $r) => [
                    'id' => $r->id,
                    'request_number' => $r->request_number,
                    'emergency_type' => $r->emergency_type ?? $r->request_type,
                    'location_name' => $r->location_name,
                    'camp_name' => $r->shelter?->shelter_name,
                    'people_affected' => (int) ($r->people_affected ?? 1),
                    'status' => $r->status,
                    'updated_at' => $r->updated_at?->toIso8601String(),
                ])->values(),
            ],
        ]);
    }

    /**
     * Get the authenticated Organization Admin account and organization profile.
     */
    public function profile(Request $request): JsonResponse
    {
        $user = $request->user();
        $org = $this->resolveOrganization($request);

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ],
            'organization' => [
                'id' => $org->id,
                'name' => $org->name,
                'type' => $org->type,
                'registration_number' => $org->registration_number,
                'email' => $org->email,
                'phone' => $org->phone,
                'area' => $org->area,
                'status' => $org->status,
                'description' => $org->description,
            ],
        ]);
    }

    /**
     * Update the authenticated Organization Admin's user profile/password and owned organization details.
     */
    public function updateProfile(UpdateOrgProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $org = $this->resolveOrganization($request);
        $validated = $request->validated();

        if (! empty($validated['new_password'])) {
            if (! Hash::check((string) ($validated['current_password'] ?? ''), (string) $user->password)) {
                return response()->json([
                    'message' => 'Current password is incorrect.',
                    'errors' => ['current_password' => ['Current password is incorrect.']],
                ], 422);
            }
            $user->password = $validated['new_password'];
        }

        if (array_key_exists('name', $validated)) {
            $user->name = trim((string) $validated['name']);
        }
        $user->save();

        $orgUpdates = [];
        if (array_key_exists('organization_name', $validated)) {
            $orgUpdates['name'] = trim((string) $validated['organization_name']);
        }
        foreach (['phone', 'area', 'description'] as $field) {
            if (array_key_exists($field, $validated)) {
                $orgUpdates[$field] = is_string($validated[$field]) ? trim($validated[$field]) : $validated[$field];
            }
        }
        if ($orgUpdates !== []) {
            $org->update($orgUpdates);
        }

        return response()->json([
            'message' => 'Organization profile and settings updated.',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ],
            'organization' => [
                'id' => $org->id,
                'name' => $org->name,
                'type' => $org->type,
                'registration_number' => $org->registration_number,
                'email' => $org->email,
                'phone' => $org->phone,
                'area' => $org->area,
                'status' => $org->status,
                'description' => $org->description,
            ],
        ]);
    }

    private function volunteerBelongsToOrg(Volunteer $volunteer, Organization $org): bool
    {
        $orgId = (int) $org->id;
        if ((int) ($volunteer->organization_id ?? 0) === $orgId) {
            return true;
        }
        if (! empty($org->area) && stripos((string) ($volunteer->assigned_area ?? ''), trim($org->area)) !== false) {
            return true;
        }

        return $volunteer->shelter_id
            && Shelter::where('shelter_id', $volunteer->shelter_id)->where('organization_id', $orgId)->exists();
    }
}
