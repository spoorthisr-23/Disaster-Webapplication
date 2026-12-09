<?php

namespace Tests\Feature;

use App\Models\CampInventory;
use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase6ResourceCollectionTimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config()->set('routing.cache_ttl_seconds', 0);
        config()->set('resource_collection.base_prep_minutes', 5.0);
        config()->set('resource_collection.per_item_minutes', 2.0);
        config()->set('resource_collection.per_unit_minutes', 0.25);
        config()->set('resource_collection.min_handling_minutes', 3.0);
        config()->set('resource_collection.default_units_per_person', 1);
        config()->set('resource_collection.at_camp_threshold_km', 0.2);
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withToken($token);
    }

    private function seedScenario(array $sosOverrides = []): array
    {
        $org = Organization::create([
            'name' => 'Red Cross Supply Ops',
            'type' => 'ngo',
            'registration_number' => 'RC-PH6-' . uniqid(),
            'email' => 'orgph6@example.org',
            'phone' => '9000060000',
            'area' => 'Bengaluru',
            'status' => 'active',
        ]);

        $otherOrg = Organization::create([
            'name' => 'External Relief Corp',
            'type' => 'ngo',
            'registration_number' => 'EX-PH6-' . uniqid(),
            'email' => 'exph6@example.org',
            'phone' => '9000060001',
            'area' => 'Chennai',
            'status' => 'active',
        ]);

        $campA = Shelter::create([
            'shelter_name' => 'Highland Heights Supply Camp',
            'camp_type' => 'relief_camp',
            'area' => 'Highland Heights',
            'latitude' => 12.9850,
            'longitude' => 77.6100,
            'capacity' => 300,
            'current_occupancy' => 40,
            'status' => 'OPEN',
            'organization_id' => $org->id,
        ]);

        $campSameOrgB = Shelter::create([
            'shelter_name' => 'East Depot Backup Camp',
            'camp_type' => 'relief_camp',
            'area' => 'East Sector',
            'latitude' => 12.9900,
            'longitude' => 77.6200,
            'capacity' => 250,
            'current_occupancy' => 20,
            'status' => 'OPEN',
            'organization_id' => $org->id,
        ]);

        $otherOrgCamp = Shelter::create([
            'shelter_name' => 'External Warehouse Camp',
            'camp_type' => 'relief_camp',
            'area' => 'External Zone',
            'latitude' => 12.9720,
            'longitude' => 77.5950,
            'capacity' => 200,
            'current_occupancy' => 10,
            'status' => 'OPEN',
            'organization_id' => $otherOrg->id,
        ]);

        $campAdminA = User::create([
            'name' => 'Camp Admin Highland',
            'email' => 'campa.ph6@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $org->id,
            'shelter_id' => $campA->shelter_id,
            'is_active' => true,
        ]);

        $waterRes = Resource::create([
            'item_name' => 'Drinking Water Pack (10L)',
            'category' => 'Water & Hydration',
            'quantity_available' => 500,
            'unit' => 'packs',
            'organization_id' => $org->id,
            'warehouse_location' => 'Main Depot',
            'last_updated' => now(),
        ]);

        $medRes = Resource::create([
            'item_name' => 'Trauma First Aid Kit',
            'category' => 'Medical Supplies',
            'quantity_available' => 300,
            'unit' => 'kits',
            'organization_id' => $org->id,
            'warehouse_location' => 'Main Depot',
            'last_updated' => now(),
        ]);

        $extWaterRes = Resource::create([
            'item_name' => 'Drinking Water Bottle Case',
            'category' => 'Water & Hydration',
            'quantity_available' => 900,
            'unit' => 'cases',
            'organization_id' => $otherOrg->id,
            'warehouse_location' => 'External Depot',
            'last_updated' => now(),
        ]);

        $sos = EmergencyRequest::create(array_merge([
            'request_number' => 'DMS-SOS-2026-60001',
            'request_type' => 'SOS',
            'emergency_type' => 'Medical Emergency',
            'description' => 'Need medical kits and clean water',
            'required_resources' => ['medical', 'water'],
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'location_name' => 'MG Road Hub',
            'shelter_id' => $campA->shelter_id,
            'organization_id' => $org->id,
            'people_affected' => 4,
            'priority' => 'critical',
            'status' => 'pending',
        ], $sosOverrides));

        return compact(
            'org',
            'otherOrg',
            'campA',
            'campSameOrgB',
            'otherOrgCamp',
            'campAdminA',
            'waterRes',
            'medRes',
            'extWaterRes',
            'sos'
        );
    }

    private function createVolunteer(array $attrs): array
    {
        $vol = Volunteer::create([
            'name' => $attrs['name'],
            'phone' => $attrs['phone'] ?? '+9199000' . random_int(10000, 99999),
            'skills' => $attrs['skills'] ?? 'First Aid, Medical',
            'experience_years' => 3,
            'assigned_area' => 'Highland Heights',
            'organization_id' => $attrs['organization_id'],
            'shelter_id' => $attrs['shelter_id'] ?? null,
            'is_available' => true,
            'assignment_status' => 'available',
            'current_latitude' => $attrs['lat'] ?? null,
            'current_longitude' => $attrs['lng'] ?? null,
            'location_shared_at' => $attrs['shared_at'] ?? null,
            'created_at' => now(),
        ]);

        $vol->forceFill(['volunteer_code' => 'VOL-2026-' . $vol->volunteer_id])->save();

        $user = User::create([
            'name' => $attrs['name'],
            'email' => $attrs['email'],
            'password' => Hash::make('Secret@123'),
            'role' => 'volunteer',
            'organization_id' => $attrs['organization_id'],
            'shelter_id' => $attrs['shelter_id'] ?? null,
            'volunteer_id' => $vol->volunteer_id,
            'is_active' => true,
        ]);

        $vol->forceFill(['user_id' => $user->id])->save();

        return ['volunteer' => $vol->fresh(), 'user' => $user];
    }

    public function test_calculates_non_zero_collection_time_from_camp_inventory_for_at_camp_and_away_volunteers(): void
    {
        $s = $this->seedScenario(['people_affected' => 4]);

        CampInventory::create([
            'shelter_id' => $s['campA']->shelter_id,
            'resource_id' => $s['waterRes']->resource_id,
            'quantity' => 40,
        ]);
        CampInventory::create([
            'shelter_id' => $s['campA']->shelter_id,
            'resource_id' => $s['medRes']->resource_id,
            'quantity' => 20,
        ]);

        // Volunteer 1: At Camp A (camp_fallback -> 0 travel to camp, handling = 5 + 2*2 + 8*0.25 = 11.0 min)
        $volAtCamp = $this->createVolunteer([
            'name' => 'At-Camp Medic',
            'email' => 'atcamp@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => null,
            'lng' => null,
            'shared_at' => null,
        ]);

        // Volunteer 2: Live GPS away from Camp A (77.5900, 12.9650 -> +6.0 min road travel to Camp A)
        $volAway = $this->createVolunteer([
            'name' => 'Field Away Medic',
            'email' => 'away@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9650,
            'lng' => 77.5900,
            'shared_at' => now()->subMinutes(5),
        ]);

        Http::fake([
            // Camp A (77.610000,12.985000) -> SOS (77.594600,12.971600): 480s = 8.0 min
            'router.project-osrm.org/route/v1/driving/77.610000,12.985000;77.594600,12.971600*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 3100, 'duration' => 480]],
            ], 200),
            // Vol Away (77.590000,12.965000) -> SOS: 180s direct
            'router.project-osrm.org/route/v1/driving/77.590000,12.965000;77.594600,12.971600*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 1100, 'duration' => 180]],
            ], 200),
            // Vol Away -> Camp A (77.610000,12.985000): 360s = 6.0 min
            'router.project-osrm.org/route/v1/driving/77.590000,12.965000;77.610000,12.985000*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 3800, 'duration' => 360]],
            ], 200),
        ]);

        $token = $s['campAdminA']->createToken('ca')->plainTextToken;
        $res = $this->asToken($token)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200)
            ->assertJsonPath('resource_collection.status', 'available')
            ->assertJsonPath('resource_collection.collection_camp.shelter_id', $s['campA']->shelter_id)
            ->assertJsonPath('resource_collection.collection_handling_minutes', 11)
            ->assertJsonPath('resource_collection.total_requested_units', 8)
            ->assertJsonPath('resource_collection.total_available_units', 8)
            ->assertJsonPath('resource_collection.total_shortage_units', 0);

        $volunteers = $res->json('volunteers');
        $this->assertCount(2, $volunteers);

        // At-camp volunteer finishes collection (11m) + camp->SOS (8m) = 19m total, beating Away volunteer (17m + 8m = 25m)
        $this->assertSame($volAtCamp['volunteer']->volunteer_id, $volunteers[0]['volunteer_id']);
        $this->assertSame('at_camp', $volunteers[0]['collection_route_status']);
        $this->assertEquals(11.0, $volunteers[0]['estimated_collection_time_minutes']);
        $this->assertSame(660, $volunteers[0]['estimated_collection_time_seconds']);
        $this->assertEquals(19.0, $volunteers[0]['total_estimated_response_minutes']);
        $this->assertGreaterThan(0, $volunteers[0]['estimated_collection_time_minutes']);

        $this->assertSame($volAway['volunteer']->volunteer_id, $volunteers[1]['volunteer_id']);
        $this->assertSame('route_available', $volunteers[1]['collection_route_status']);
        $this->assertEquals(6.0, $volunteers[1]['volunteer_to_collection_camp_minutes']);
        $this->assertEquals(17.0, $volunteers[1]['estimated_collection_time_minutes']);
        $this->assertEquals(25.0, $volunteers[1]['total_estimated_response_minutes']);
    }

    public function test_falls_back_to_same_org_camp_and_excludes_external_org_inventory(): void
    {
        $s = $this->seedScenario(['people_affected' => 2]);

        // Camp A has zero stock; External org camp has stock (MUST be ignored!)
        CampInventory::create([
            'shelter_id' => $s['otherOrgCamp']->shelter_id,
            'resource_id' => $s['extWaterRes']->resource_id,
            'quantity' => 500,
        ]);

        // Same-org backup camp holds water + medical
        CampInventory::create([
            'shelter_id' => $s['campSameOrgB']->shelter_id,
            'resource_id' => $s['waterRes']->resource_id,
            'quantity' => 25,
        ]);
        CampInventory::create([
            'shelter_id' => $s['campSameOrgB']->shelter_id,
            'resource_id' => $s['medRes']->resource_id,
            'quantity' => 15,
        ]);

        $vol = $this->createVolunteer([
            'name' => 'Org Fallback Runner',
            'email' => 'runner@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9780,
            'lng' => 77.6000,
            'shared_at' => now()->subMinutes(5),
        ]);

        Http::fake([
            'router.project-osrm.org/route/v1/driving/*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 2200, 'duration' => 300]],
            ], 200),
        ]);

        $token = $s['campAdminA']->createToken('ca')->plainTextToken;
        $res = $this->asToken($token)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200)
            ->assertJsonPath('resource_collection.status', 'available')
            ->assertJsonPath('resource_collection.collection_camp.shelter_id', $s['campSameOrgB']->shelter_id)
            ->assertJsonPath('resource_collection.collection_camp.is_sos_assigned_camp', false);

        $first = $res->json('volunteers.0');
        $this->assertSame($vol['volunteer']->volunteer_id, $first['volunteer_id']);
        $this->assertSame($s['campSameOrgB']->shelter_id, $first['assigned_collection_camp']['shelter_id']);
        $this->assertGreaterThan(5.0, $first['estimated_collection_time_minutes']);
    }

    public function test_handles_insufficient_and_completely_unavailable_resources_honestly(): void
    {
        $s = $this->seedScenario([
            'required_resources' => ['medical', 'water'],
            'people_affected' => 10,
        ]);

        $vol = $this->createVolunteer([
            'name' => 'Supply Volunteer',
            'email' => 'supply.vol@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9850,
            'lng' => 77.6100,
            'shared_at' => now()->subMinutes(5),
        ]);

        Http::fake([
            'router.project-osrm.org/route/v1/driving/*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 1800, 'duration' => 240]],
            ], 200),
        ]);

        $token = $s['campAdminA']->createToken('ca')->plainTextToken;

        // 1. Completely unavailable (zero camp_inventories across org) -> collection time null
        $unavailRes = $this->asToken($token)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200)
            ->assertJsonPath('resource_collection.status', 'unavailable')
            ->assertJsonPath('resource_collection.total_shortage_units', 20)
            ->assertJsonPath('resource_collection.collection_camp', null);

        $this->assertNull($unavailRes->json('volunteers.0.estimated_collection_time_minutes'));
        $this->assertNull($unavailRes->json('volunteers.0.total_estimated_response_minutes'));

        // 2. Partial stock (needs 10 water + 10 medical; Camp A only has 4 water & 0 medical) -> insufficient + shortage breakdown
        CampInventory::create([
            'shelter_id' => $s['campA']->shelter_id,
            'resource_id' => $s['waterRes']->resource_id,
            'quantity' => 4,
        ]);

        $insuffRes = $this->asToken($token)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200)
            ->assertJsonPath('resource_collection.status', 'insufficient')
            ->assertJsonPath('resource_collection.total_available_units', 4)
            ->assertJsonPath('resource_collection.total_shortage_units', 16);

        $this->assertSame('insufficient', $insuffRes->json('volunteers.0.resource_availability_status'));
        // Handling time for partial collectable units: 5 + 1*2 + 4*0.25 = 8.0 min
        $this->assertEquals(8.0, $insuffRes->json('volunteers.0.estimated_collection_time_minutes'));
    }

    public function test_configurable_collection_times_scale_with_config_and_quantity_and_handle_route_failure(): void
    {
        $s = $this->seedScenario([
            'required_resources' => ['water'],
            'people_affected' => 12,
        ]);

        CampInventory::create([
            'shelter_id' => $s['campA']->shelter_id,
            'resource_id' => $s['waterRes']->resource_id,
            'quantity' => 100,
        ]);

        $vol = $this->createVolunteer([
            'name' => 'Logistics Helper',
            'email' => 'logistics@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9760,
            'lng' => 77.5990,
            'shared_at' => now()->subMinutes(3),
        ]);

        // Custom config values: base 10 + per_item 4 + 12 * 0.5 = 20.0 min handling
        config()->set('resource_collection.base_prep_minutes', 10.0);
        config()->set('resource_collection.per_item_minutes', 4.0);
        config()->set('resource_collection.per_unit_minutes', 0.5);

        Http::fake([
            // Direct & Camp->SOS work, but Volunteer->Camp collection leg times out!
            'router.project-osrm.org/route/v1/driving/77.599000,12.976000;77.610000,12.985000*' => function () {
                throw new ConnectionException('cURL error 28: Timeout on collection leg');
            },
            'router.project-osrm.org/route/v1/driving/*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 2000, 'duration' => 300]],
            ], 200),
        ]);

        $token = $s['campAdminA']->createToken('ca')->plainTextToken;
        $res = $this->asToken($token)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200)
            ->assertJsonPath('resource_collection.collection_handling_minutes', 20);

        // Route timeout to collection camp -> collection_route_status=route_unavailable, never fabricates travel time
        $this->assertSame('route_unavailable', $res->json('volunteers.0.collection_route_status'));
        $this->assertNull($res->json('volunteers.0.estimated_collection_time_minutes'));

        // Also check V1 coordinate query passing explicit required_resources & people_affected
        $v1Res = $this->asToken($token)
            ->getJson('/api/v1/volunteers/nearby?lat=12.9716&lng=77.5946&required_resources[]=water&people_affected=6')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.resource_collection.status', 'available')
            ->assertJsonPath('data.resource_collection.total_requested_units', 6)
            ->assertJsonPath('data.resource_collection.collection_handling_minutes', 17); // 10 + 4 + 6*0.5
    }

    public function test_sos_without_required_resources_sets_not_required_and_preserves_direct_response_time(): void
    {
        $s = $this->seedScenario([
            'emergency_type' => 'Rescue',
            'required_resources' => [],
        ]);

        $this->createVolunteer([
            'name' => 'Rescue Scout',
            'email' => 'scout@example.org',
            'skills' => 'Search, Rescue',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9740,
            'lng' => 77.5960,
            'shared_at' => now()->subMinutes(4),
        ]);

        Http::fake([
            'router.project-osrm.org/route/v1/driving/*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 1500, 'duration' => 300]],
            ], 200),
        ]);

        $token = $s['campAdminA']->createToken('ca')->plainTextToken;
        $this->asToken($token)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200)
            ->assertJsonPath('resource_collection.status', 'not_required')
            ->assertJsonPath('volunteers.0.resource_availability_status', 'not_required')
            ->assertJsonPath('volunteers.0.collection_route_status', 'not_required')
            ->assertJsonPath('volunteers.0.estimated_collection_time_minutes', 0)
            ->assertJsonPath('volunteers.0.total_estimated_response_minutes', 5);
    }
}
