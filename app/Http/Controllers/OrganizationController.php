<?php

namespace App\Http\Controllers;

use App\Models\CampInventory;
use App\Models\DisasterEvent;
use App\Models\Organization;
use App\Models\Shelter;
use App\Models\Resource;
use App\Models\Volunteer;
use App\Models\VolunteerActivityReport;
use App\Models\VolunteerAssignment;
use App\Models\VolunteerAttendance;
use App\Models\Distribution;
use App\Models\EmergencyRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $shelters = Shelter::with(['campAdmins:id,name,email,role,shelter_id,is_active'])
            ->where('organization_id', $orgId)
            ->get();
        $shelterIds = $shelters->pluck('shelter_id')->toArray();

        // 2. Resources owned by this organization
        $resources = Resource::where('organization_id', $orgId)->get();
        $resourceIds = $resources->pluck('resource_id')->toArray();

        // 3. Emergency Requests linked to this organization
        $requestsQuery = EmergencyRequest::query()->where(function ($q) use ($orgId, $shelterIds) {
            $q->where('organization_id', $orgId);
            if (!empty($shelterIds)) {
                $q->orWhereIn('shelter_id', $shelterIds);
            }
        });
        $allRequests = $requestsQuery->orderByDesc('created_at')->get();

        // 4. Distributions linked to this organization
        $distributionsQuery = Distribution::query()->where(function ($q) use ($orgId, $resourceIds) {
            $q->where('organization_id', $orgId);
            if (!empty($resourceIds)) {
                $q->orWhereIn('resource_id', $resourceIds);
            }
        });
        $allDistributions = $distributionsQuery->with(['resource', 'volunteer'])->orderByDesc('distributed_at')->get();

        // 5. Volunteers in organization's operating area OR assigned to this organization
        $volunteers = Volunteer::with(['shelter:shelter_id,shelter_name,area', 'user:id,email,is_active'])
            ->where(function ($q) use ($orgId, $org) {
                $q->where('organization_id', $orgId);
                if (!empty($org->area)) {
                    $q->orWhere('assigned_area', 'like', '%' . trim($org->area) . '%');
                }
            })->get();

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

        return response()->json([
            'organization' => [
                'id' => $org->id,
                'name' => $org->name,
                'type' => $org->type,
                'area' => $org->area,
                'registration_number' => $org->registration_number,
                'status' => $org->status,
            ],
            'statistics' => $this->buildMainStatistics($allRequests, $allDistributions, $volunteers, $resources),
            'inventory' => $this->buildInventorySummary($resources),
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
            if (Schema::hasTable('camp_inventories')) {
                $campShelterIds = array_merge(
                    $campShelterIds,
                    DB::table('camp_inventories')->whereIn('shelter_id', $shelterIds)->pluck('shelter_id')->all()
                );
            }
            if (Schema::hasTable('camp_daily_reports')) {
                $campShelterIds = array_merge(
                    $campShelterIds,
                    DB::table('camp_daily_reports')->whereIn('shelter_id', $shelterIds)->pluck('shelter_id')->all()
                );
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

            if ($sid !== null && isset($shelterCoordsById[$sid])) {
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
                'request_type' => $req->request_type,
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
            $mappedVolunteers[] = [
                'volunteer_id' => (int) $vol->volunteer_id,
                'name' => $vol->name,
                'skills' => $vol->skills,
                'assigned_area' => $vol->assigned_area,
                'shelter_id' => $sid,
                'shelter_name' => $coords['shelter_name'] ?? null,
                'is_available' => (bool) $vol->is_available,
                'assignment_status' => $vol->assignment_status,
                'current_activity' => $vol->current_activity,
                'latitude' => $coords['latitude'] ?? null,
                'longitude' => $coords['longitude'] ?? null,
                'coordinate_source' => $coords ? 'assigned_shelter' : null,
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

        $inOrg = (int) $volunteer->organization_id === (int) $org->id;
        $inArea = !empty($org->area) && stripos((string) ($volunteer->assigned_area ?? ''), trim($org->area)) !== false;
        $inOrgCamp = $volunteer->shelter_id && Shelter::where('shelter_id', $volunteer->shelter_id)->where('organization_id', $org->id)->exists();

        if (!$inOrg && !$inArea && !$inOrgCamp) {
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

        $validated['organization_id'] = $org->id;
        $validated['distributed_at'] = now();

        $distribution = DB::transaction(function () use ($validated) {
            if ($validated['delivery_status'] === 'completed') {
                $resource = Resource::where('resource_id', $validated['resource_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $resource->quantity_available = max(0, (int) $resource->quantity_available - (int) $validated['quantity_distributed']);
                $resource->last_updated = now();
                $resource->save();
            }

            return Distribution::create($validated);
        });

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
}
