<?php

namespace Tests\Feature;

use App\Models\CampInventory;
use App\Models\EmergencyRequest;
use App\Models\EmergencyRequestStatusHistory;
use App\Models\InventoryReservation;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrganizationSosRescueCoordinationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'router.project-osrm.org/route/v1/*' => function (HttpClientRequest $request) {
                $path = parse_url($request->url(), PHP_URL_PATH) ?: '';
                if (preg_match('/\/([-0-9.]+),([-0-9.]+);([-0-9.]+),([-0-9.]+)/', $path, $m)) {
                    $dist = abs((float) $m[3] - (float) $m[1]) + abs((float) $m[4] - (float) $m[2]);
                    $meters = max(200.0, round($dist * 111000 * 1.2, 1));
                    $seconds = max(30.0, round($meters / 9.0, 1));

                    return Http::response([
                        'code' => 'Ok',
                        'routes' => [['distance' => $meters, 'duration' => $seconds]],
                    ], 200);
                }

                return Http::response(['code' => 'NoRoute', 'routes' => []], 200);
            },
        ]);
    }

    private function seedOrgScenario(): array
    {
        $orgA = Organization::create([
            'name' => 'Org Alpha Relief',
            'registration_number' => 'ORG-A-900',
            'phone' => '9999900001',
            'email' => 'alpha@org.test',
            'area' => 'Bengaluru',
            'status' => 'active',
        ]);

        $orgB = Organization::create([
            'name' => 'Org Beta Relief',
            'registration_number' => 'ORG-B-900',
            'phone' => '9999900002',
            'email' => 'beta@org.test',
            'area' => 'Mysuru',
            'status' => 'active',
        ]);

        $orgUserA = User::create([
            'name' => 'Alpha Coordinator',
            'email' => 'coord.a@org.test',
            'password' => Hash::make('Secret@123'),
            'role' => 'organization',
            'is_active' => true,
            'organization_id' => $orgA->id,
        ]);

        $orgUserB = User::create([
            'name' => 'Beta Coordinator',
            'email' => 'coord.b@org.test',
            'password' => Hash::make('Secret@123'),
            'role' => 'organization',
            'is_active' => true,
            'organization_id' => $orgB->id,
        ]);

        $campA = Shelter::create([
            'shelter_name' => 'Bengaluru Central Camp',
            'camp_type' => 'relief_camp',
            'area' => 'Bengaluru',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'capacity' => 200,
            'current_occupancy' => 20,
            'status' => 'OPEN',
            'organization_id' => $orgA->id,
        ]);

        $campAdminA = User::create([
            'name' => 'Camp Admin A',
            'email' => 'camp.a@org.test',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'is_active' => true,
            'organization_id' => $orgA->id,
            'shelter_id' => $campA->shelter_id,
        ]);

        $waterRes = Resource::create([
            'item_name' => 'Drinking Water Pack (10L)',
            'category' => 'Water',
            'quantity_available' => 100,
            'unit' => 'packs',
            'warehouse_location' => 'Bengaluru Hub',
            'organization_id' => $orgA->id,
        ]);

        CampInventory::create([
            'shelter_id' => $campA->shelter_id,
            'resource_id' => $waterRes->resource_id,
            'quantity' => 50,
            'reserved_quantity' => 0,
            'minimum_threshold' => 5,
        ]);

        $sosA = EmergencyRequest::create([
            'request_number' => 'DMS-ORG-SOS-001',
            'client_message_id' => 'org-sos-msg-001',
            'request_type' => 'sos',
            'emergency_type' => 'Flood Rescue',
            'description' => 'Needs drinking water and medical kit',
            'location_name' => 'Bengaluru East',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'people_affected' => 4,
            'required_resources' => ['water'],
            'priority' => 'high',
            'status' => 'pending',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA->shelter_id,
        ]);

        $sosB = EmergencyRequest::create([
            'request_number' => 'DMS-ORG-SOS-999',
            'client_message_id' => 'org-sos-msg-999',
            'request_type' => 'sos',
            'emergency_type' => 'Landslide',
            'description' => 'Foreign org emergency',
            'location_name' => 'Mysuru Outer',
            'latitude' => 12.2958,
            'longitude' => 76.6394,
            'people_affected' => 2,
            'required_resources' => ['rescue'],
            'priority' => 'medium',
            'status' => 'pending',
            'organization_id' => $orgB->id,
        ]);

        return compact('orgA', 'orgB', 'orgUserA', 'orgUserB', 'campA', 'campAdminA', 'waterRes', 'sosA', 'sosB');
    }

    public function test_auto_expanding_radius_discovers_volunteers_at_150_and_200_km_and_handles_empty_200_km(): void
    {
        $ctx = $this->seedOrgScenario();

        // ~125 km east of (12.9716, 77.5946): +1.15 deg longitude ≈ 124.7 km
        $vol125User = User::create([
            'name' => 'Volunteer 125km',
            'email' => 'vol125@org.test',
            'password' => Hash::make('Secret@123'),
            'role' => 'volunteer',
            'is_active' => true,
            'organization_id' => $ctx['orgA']->id,
            'shelter_id' => $ctx['campA']->shelter_id,
        ]);
        $vol125 = Volunteer::create([
            'user_id' => $vol125User->id,
            'volunteer_code' => 'VOL-125',
            'name' => 'Volunteer 125km',
            'email' => 'vol125@org.test',
            'phone' => '9000000125',
            'skills' => 'water, rescue',
            'assigned_area' => 'Outer Belt',
            'is_available' => true,
            'assignment_status' => 'available',
            'current_latitude' => 12.9716,
            'current_longitude' => 78.7446,
            'location_shared_at' => now(),
            'organization_id' => $ctx['orgA']->id,
            'shelter_id' => $ctx['campA']->shelter_id,
        ]);

        Sanctum::actingAs($ctx['orgUserA']);

        // Fixed 100 km query returns 0 candidates
        $this->getJson("/api/organization/sos-requests/{$ctx['sosA']->id}/nearby-volunteers?radius_km=100")
            ->assertOk()
            ->assertJsonPath('criteria.search_radius_km', 100)
            ->assertJsonPath('criteria.radius_expanded', false)
            ->assertJsonPath('criteria.returned_count', 0);

        // Auto-expanding 100 -> 150 -> 200 finds Volunteer 125km in the 150 km ring
        $this->getJson("/api/organization/sos-requests/{$ctx['sosA']->id}/nearby-volunteers?radius_km=100&expand_radius=true&freshness_minutes=60")
            ->assertOk()
            ->assertJsonPath('criteria.initial_radius_km', 100)
            ->assertJsonPath('criteria.search_radius_km', 150)
            ->assertJsonPath('criteria.radius_expanded', true)
            ->assertJsonPath('criteria.expansion_steps', [100, 150])
            ->assertJsonPath('criteria.returned_count', 1)
            ->assertJsonPath('volunteers.0.volunteer_id', $vol125->volunteer_id);

        // Move volunteer out to ~175 km (+1.62 deg lng ≈ 175.6 km) -> expands to 200 km
        $vol125->update(['current_longitude' => 79.2146]);
        $this->getJson("/api/organization/sos-requests/{$ctx['sosA']->id}/nearby-volunteers?radius_km=100&expand_radius=true&freshness_minutes=60")
            ->assertOk()
            ->assertJsonPath('criteria.search_radius_km', 200)
            ->assertJsonPath('criteria.radius_expanded', true)
            ->assertJsonPath('criteria.expansion_steps', [100, 150, 200])
            ->assertJsonPath('criteria.returned_count', 1);

        // Move volunteer beyond 200 km (~250 km) -> evaluates [100, 150, 200] and returns 0 cleanly
        $vol125->update(['current_longitude' => 79.9000]);
        $this->getJson("/api/organization/sos-requests/{$ctx['sosA']->id}/nearby-volunteers?radius_km=100&expand_radius=true&freshness_minutes=60")
            ->assertOk()
            ->assertJsonPath('criteria.search_radius_km', 200)
            ->assertJsonPath('criteria.expansion_steps', [100, 150, 200])
            ->assertJsonPath('criteria.returned_count', 0);
    }

    public function test_organization_admin_updates_sos_status_and_cancellation_releases_reservations_and_assignments(): void
    {
        $ctx = $this->seedOrgScenario();

        $volUser = User::create([
            'name' => 'Field Volunteer',
            'email' => 'field@org.test',
            'password' => Hash::make('Secret@123'),
            'role' => 'volunteer',
            'is_active' => true,
            'organization_id' => $ctx['orgA']->id,
            'shelter_id' => $ctx['campA']->shelter_id,
        ]);
        $vol = Volunteer::create([
            'user_id' => $volUser->id,
            'volunteer_code' => 'VOL-001',
            'name' => 'Field Volunteer',
            'email' => 'field@org.test',
            'phone' => '9000000001',
            'skills' => 'water, rescue',
            'assigned_area' => 'Bengaluru',
            'is_available' => true,
            'assignment_status' => 'available',
            'current_latitude' => 12.9750,
            'current_longitude' => 77.6000,
            'location_shared_at' => now(),
            'organization_id' => $ctx['orgA']->id,
            'shelter_id' => $ctx['campA']->shelter_id,
        ]);

        Sanctum::actingAs($ctx['orgUserA']);

        // Assign volunteer -> reserves 4 water packs for SOS-001
        $assignRes = $this->postJson("/api/organization/sos-requests/{$ctx['sosA']->id}/assign-volunteer", [
            'volunteer_id' => $vol->volunteer_id,
            'assistance_category' => 'water',
        ])->assertCreated();

        $assignmentId = $assignRes->json('assignment.id');
        $this->assertDatabaseHas('inventory_reservations', [
            'volunteer_assignment_id' => $assignmentId,
            'status' => 'reserved',
            'reserved_quantity' => 4,
        ]);

        // Cancel SOS via Organization status endpoint -> releases reservation & restores volunteer availability
        $this->patchJson("/api/organization/sos-requests/{$ctx['sosA']->id}/status", [
            'status' => 'cancelled',
            'note' => 'Caller reached safety',
        ])
            ->assertOk()
            ->assertJsonPath('sos_request.status', 'cancelled');

        $this->assertDatabaseHas('inventory_reservations', [
            'volunteer_assignment_id' => $assignmentId,
            'status' => 'released',
        ]);
        $this->assertSame(0, (int) CampInventory::where('shelter_id', $ctx['campA']->shelter_id)->first()->reserved_quantity);
        $this->assertTrue((bool) $vol->fresh()->is_available);
        $this->assertSame('available', $vol->fresh()->assignment_status);

        // Terminal -> processing should fail with 422
        $this->patchJson("/api/organization/sos-requests/{$ctx['sosA']->id}/status", [
            'status' => 'processing',
        ])->assertStatus(422);

        $this->assertGreaterThanOrEqual(
            2,
            EmergencyRequestStatusHistory::where('emergency_request_id', $ctx['sosA']->id)->count()
        );
    }

    public function test_organization_sos_status_endpoint_enforces_role_and_organization_isolation(): void
    {
        $ctx = $this->seedOrgScenario();

        // Unauthenticated blocked
        $this->patchJson("/api/organization/sos-requests/{$ctx['sosA']->id}/status", ['status' => 'processing'])
            ->assertStatus(401);

        // Camp Admin blocked from Organization endpoint
        Sanctum::actingAs($ctx['campAdminA']);
        $this->patchJson("/api/organization/sos-requests/{$ctx['sosA']->id}/status", ['status' => 'processing'])
            ->assertStatus(403);

        // Cross-org coordinator blocked from updating Org A SOS
        Sanctum::actingAs($ctx['orgUserB']);
        $this->patchJson("/api/organization/sos-requests/{$ctx['sosA']->id}/status", ['status' => 'processing'])
            ->assertStatus(403);

        // Org A updates its own SOS through lifecycle cleanly
        Sanctum::actingAs($ctx['orgUserA']);
        $this->patchJson("/api/organization/sos-requests/{$ctx['sosA']->id}/status", [
            'status' => 'processing',
            'note' => 'Reviewing team availability',
        ])
            ->assertOk()
            ->assertJsonPath('sos_request.status', 'processing');

        $this->patchJson("/api/organization/sos-requests/{$ctx['sosA']->id}/status", ['status' => 'in_progress'])
            ->assertOk()
            ->assertJsonPath('sos_request.status', 'in_progress');

        $this->patchJson("/api/organization/sos-requests/{$ctx['sosA']->id}/status", ['status' => 'resolved'])
            ->assertOk()
            ->assertJsonPath('sos_request.status', 'resolved');
    }
}
