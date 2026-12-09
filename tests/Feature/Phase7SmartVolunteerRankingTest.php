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

class Phase7SmartVolunteerRankingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config()->set('routing.cache_ttl_seconds', 0);
        config()->set('resource_collection.base_prep_minutes', 5.0);
        config()->set('resource_collection.per_item_minutes', 2.0);
        config()->set('resource_collection.per_unit_minutes', 0.5);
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
            'name' => 'Smart Dispatch Relief',
            'type' => 'ngo',
            'registration_number' => 'SD-PH7-' . uniqid(),
            'email' => 'orgph7@example.org',
            'phone' => '9000070000',
            'area' => 'Bengaluru',
            'status' => 'active',
        ]);

        // Collection Camp A at (12.9850, 77.6100)
        $campA = Shelter::create([
            'shelter_name' => 'Highland Heights Supply Hub',
            'camp_type' => 'relief_camp',
            'area' => 'Highland Heights',
            'latitude' => 12.9850,
            'longitude' => 77.6100,
            'capacity' => 300,
            'current_occupancy' => 40,
            'status' => 'OPEN',
            'organization_id' => $org->id,
        ]);

        $campAdmin = User::create([
            'name' => 'Camp Admin Highland',
            'email' => 'camp.ph7@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $org->id,
            'shelter_id' => $campA->shelter_id,
            'is_active' => true,
        ]);

        $water = Resource::create([
            'item_name' => 'Drinking Water Pack (10L)',
            'category' => 'Water & Hydration',
            'quantity_available' => 500,
            'unit' => 'packs',
            'organization_id' => $org->id,
            'warehouse_location' => 'Main Depot',
            'last_updated' => now(),
        ]);

        CampInventory::create([
            'shelter_id' => $campA->shelter_id,
            'resource_id' => $water->resource_id,
            'quantity' => 50,
        ]);

        // SOS at (12.9716, 77.5946), people_affected = 4 -> 1 item, 4 units -> handling = 5 + 2 + 4*0.5 = 9.0 min (540s)
        $sos = EmergencyRequest::create(array_merge([
            'request_number' => 'DMS-SOS-2026-70001',
            'request_type' => 'SOS',
            'emergency_type' => 'Water & Food Support',
            'description' => 'Need clean drinking water',
            'required_resources' => ['water'],
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'location_name' => 'MG Road Hub',
            'shelter_id' => $campA->shelter_id,
            'organization_id' => $org->id,
            'people_affected' => 4,
            'priority' => 'critical',
            'status' => 'pending',
        ], $sosOverrides));

        return compact('org', 'campA', 'campAdmin', 'water', 'sos');
    }

    private function createVolunteer(array $attrs): array
    {
        $vol = Volunteer::create([
            'name' => $attrs['name'],
            'phone' => '+9199000' . random_int(10000, 99999),
            'skills' => $attrs['skills'] ?? 'Water Distribution, Relief',
            'experience_years' => 2,
            'assigned_area' => 'Highland Heights',
            'organization_id' => $attrs['organization_id'],
            'shelter_id' => $attrs['shelter_id'],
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
            'shelter_id' => $attrs['shelter_id'],
            'volunteer_id' => $vol->volunteer_id,
            'is_active' => true,
        ]);

        $vol->forceFill(['user_id' => $user->id])->save();

        return ['volunteer' => $vol->fresh(), 'user' => $user];
    }

    public function test_ranks_volunteers_by_lowest_total_estimated_delivery_time_not_geographical_distance(): void
    {
        $s = $this->seedScenario();

        // Vol A: VERY close geographically to SOS (12.9720, 77.5950 -> ~0.06 km), direct road = 4.0 min (240s),
        // but must travel 6.0 min (360s) to Supply Hub -> Collection = 6 + 9 = 15.0 min -> Total = 4 + 15 = 19.0 min
        $volGeoClosest = $this->createVolunteer([
            'name' => 'Geo Closest Volunteer',
            'email' => 'geoclose@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9720,
            'lng' => 77.5950,
            'shared_at' => now()->subMinutes(4),
        ]);

        // Vol B: Geographically FARTHER (~2.2 km at 12.9850, 77.6100 = at Supply Hub), road to SOS = 6.0 min (360s),
        // at collection camp (0m travel) -> Collection = 9.0 min -> Total = 6 + 9 = 15.0 min (LOWEST!)
        $volSmartFastest = $this->createVolunteer([
            'name' => 'Smart Fastest Delivery',
            'email' => 'smartfastest@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9850,
            'lng' => 77.6100,
            'shared_at' => now()->subMinutes(4),
        ]);

        Http::fake([
            // Vol GeoClosest -> SOS: 240s = 4.0 min
            'router.project-osrm.org/route/v1/driving/77.595000,12.972000;77.594600,12.971600*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 450, 'duration' => 240]],
            ], 200),
            // Vol GeoClosest -> Camp A: 360s = 6.0 min
            'router.project-osrm.org/route/v1/driving/77.595000,12.972000;77.610000,12.985000*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 3100, 'duration' => 360]],
            ], 200),
            // Vol SmartFastest (Camp A) -> SOS: 360s = 6.0 min
            'router.project-osrm.org/route/v1/driving/77.610000,12.985000;77.594600,12.971600*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 2800, 'duration' => 360]],
            ], 200),
        ]);

        $token = $s['campAdmin']->createToken('ca')->plainTextToken;
        $res = $this->asToken($token)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200)
            ->assertJsonPath('criteria.ranking_strategy', 'smart_total_delivery_time')
            ->assertJsonPath('criteria.complete_delivery_estimates_count', 2)
            ->assertJsonPath('criteria.incomplete_delivery_estimates_count', 0);

        $volunteers = $res->json('volunteers');
        $this->assertCount(2, $volunteers);

        // Rank #1: SmartFastest (15.0 min total = 6.0 min road + 9.0 min collection), even though distance_km is larger!
        $this->assertSame($volSmartFastest['volunteer']->volunteer_id, $volunteers[0]['volunteer_id']);
        $this->assertSame(1, $volunteers[0]['recommendation_rank']);
        $this->assertTrue($volunteers[0]['is_recommended']);
        $this->assertSame('estimate_available', $volunteers[0]['delivery_estimate_status']);
        $this->assertEquals(6.0, $volunteers[0]['road_travel_time_minutes']);
        $this->assertEquals(9.0, $volunteers[0]['resource_collection_time_minutes']);
        $this->assertEquals(15.0, $volunteers[0]['total_estimated_delivery_time_minutes']);
        $this->assertSame(900, $volunteers[0]['total_estimated_delivery_time_seconds']);

        // Rank #2: GeoClosest (19.0 min total = 4.0 min road + 15.0 min collection)
        $this->assertSame($volGeoClosest['volunteer']->volunteer_id, $volunteers[1]['volunteer_id']);
        $this->assertSame(2, $volunteers[1]['recommendation_rank']);
        $this->assertEquals(4.0, $volunteers[1]['road_travel_time_minutes']);
        $this->assertEquals(15.0, $volunteers[1]['resource_collection_time_minutes']);
        $this->assertEquals(19.0, $volunteers[1]['total_estimated_delivery_time_minutes']);
        $this->assertSame(1140, $volunteers[1]['total_estimated_delivery_time_seconds']);

        // Confirm distance_km was indeed smaller for Rank #2 than Rank #1
        $this->assertGreaterThan($volunteers[1]['distance_km'], $volunteers[0]['distance_km']);
    }

    public function test_handles_missing_and_unavailable_estimates_below_complete_ranked_volunteers(): void
    {
        $s = $this->seedScenario();

        // Vol Complete: Complete estimate (8m road + 9m collection = 17m total)
        $volComplete = $this->createVolunteer([
            'name' => 'Complete Estimate Volunteer',
            'email' => 'complete@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9850,
            'lng' => 77.6100,
            'shared_at' => now()->subMinutes(5),
        ]);

        // Vol Missing Collection Leg: Road route works (2m!), but collection camp leg times out -> total unavailable
        $volMissingCollection = $this->createVolunteer([
            'name' => 'Missing Collection Leg Volunteer',
            'email' => 'misscoll@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9730,
            'lng' => 77.5960,
            'shared_at' => now()->subMinutes(5),
        ]);

        // Vol No Road Route: OSRM returns NoRoute to SOS -> completely unavailable route & total delivery
        $volNoRoad = $this->createVolunteer([
            'name' => 'No Road Route Volunteer',
            'email' => 'noroad@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9740,
            'lng' => 77.5970,
            'shared_at' => now()->subMinutes(5),
        ]);

        Http::fake([
            // Complete Vol -> SOS: 480s (8.0m)
            'router.project-osrm.org/route/v1/driving/77.610000,12.985000;77.594600,12.971600*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 3000, 'duration' => 480]],
            ], 200),
            // MissingCollection -> SOS: 120s (2.0m), but -> Camp A times out!
            'router.project-osrm.org/route/v1/driving/77.596000,12.973000;77.594600,12.971600*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 800, 'duration' => 120]],
            ], 200),
            'router.project-osrm.org/route/v1/driving/77.596000,12.973000;77.610000,12.985000*' => function () {
                throw new ConnectionException('Timeout reaching collection camp');
            },
            // NoRoad -> SOS: NoRoute, -> Camp A works
            'router.project-osrm.org/route/v1/driving/77.597000,12.974000;77.594600,12.971600*' => Http::response([
                'code' => 'NoRoute',
                'routes' => [],
            ], 200),
            'router.project-osrm.org/route/v1/driving/77.597000,12.974000;77.610000,12.985000*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 2500, 'duration' => 300]],
            ], 200),
        ]);

        $token = $s['campAdmin']->createToken('ca')->plainTextToken;
        $res = $this->asToken($token)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200)
            ->assertJsonPath('criteria.complete_delivery_estimates_count', 1)
            ->assertJsonPath('criteria.incomplete_delivery_estimates_count', 2);

        $volunteers = $res->json('volunteers');
        $this->assertCount(3, $volunteers);

        // #1: Complete estimate wins
        $this->assertSame($volComplete['volunteer']->volunteer_id, $volunteers[0]['volunteer_id']);
        $this->assertSame('estimate_available', $volunteers[0]['delivery_estimate_status']);
        $this->assertEquals(17.0, $volunteers[0]['total_estimated_delivery_time_minutes']);
        $this->assertSame(1, $volunteers[0]['recommendation_rank']);

        // #2: Missing collection leg keeps road travel (2.0m), marks total estimate unavailable
        $this->assertSame($volMissingCollection['volunteer']->volunteer_id, $volunteers[1]['volunteer_id']);
        $this->assertEquals(2.0, $volunteers[1]['road_travel_time_minutes']);
        $this->assertNull($volunteers[1]['resource_collection_time_minutes']);
        $this->assertNull($volunteers[1]['total_estimated_delivery_time_minutes']);
        $this->assertSame('estimate_unavailable', $volunteers[1]['delivery_estimate_status']);
        $this->assertSame(2, $volunteers[1]['recommendation_rank']);

        // #3: No road route ranks last with null recommendation_rank
        $this->assertSame($volNoRoad['volunteer']->volunteer_id, $volunteers[2]['volunteer_id']);
        $this->assertSame('route_unavailable', $volunteers[2]['route_status']);
        $this->assertNull($volunteers[2]['total_estimated_delivery_time_minutes']);
        $this->assertSame('estimate_unavailable', $volunteers[2]['delivery_estimate_status']);
        $this->assertNull($volunteers[2]['recommendation_rank']);
    }
}
