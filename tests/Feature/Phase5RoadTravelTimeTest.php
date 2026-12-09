<?php

namespace Tests\Feature;

use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use App\Services\Routing\RoadRouteResult;
use App\Services\Routing\RoadRoutingProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase5RoadTravelTimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config()->set('routing.cache_ttl_seconds', 0);
        config()->set('routing.default', 'osrm');
        config()->set('routing.providers.osrm.base_url', 'https://router.project-osrm.org');
        config()->set('routing.providers.osrm.profile', 'driving');
        config()->set('routing.providers.osrm.timeout_seconds', 5);
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withToken($token);
    }

    private function seedScenario(array $sosOverrides = []): array
    {
        $org = Organization::create([
            'name' => 'Red Cross Routing Ops',
            'type' => 'ngo',
            'registration_number' => 'RC-PH5-' . uniqid(),
            'email' => 'orgph5@example.org',
            'phone' => '9000050000',
            'area' => 'Bengaluru',
            'status' => 'active',
        ]);

        $otherOrg = Organization::create([
            'name' => 'Southern Relief NGO',
            'type' => 'ngo',
            'registration_number' => 'SR-PH5-' . uniqid(),
            'email' => 'srph5@example.org',
            'phone' => '9000050001',
            'area' => 'Mysuru',
            'status' => 'active',
        ]);

        $campA = Shelter::create([
            'shelter_name' => 'Highland Heights Recreation Center',
            'camp_type' => 'relief_camp',
            'area' => 'Highland Heights',
            'latitude' => 12.9850,
            'longitude' => 77.6100,
            'capacity' => 300,
            'current_occupancy' => 40,
            'status' => 'OPEN',
            'organization_id' => $org->id,
        ]);

        $campB = Shelter::create([
            'shelter_name' => 'North District Community Hall',
            'camp_type' => 'relief_camp',
            'area' => 'North District',
            'latitude' => 13.0200,
            'longitude' => 77.6500,
            'capacity' => 250,
            'current_occupancy' => 25,
            'status' => 'OPEN',
            'organization_id' => $otherOrg->id,
        ]);

        $campAdminA = User::create([
            'name' => 'Camp Admin A',
            'email' => 'campa.ph5@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $org->id,
            'shelter_id' => $campA->shelter_id,
            'is_active' => true,
        ]);

        $campAdminB = User::create([
            'name' => 'Camp Admin B',
            'email' => 'campb.ph5@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $otherOrg->id,
            'shelter_id' => $campB->shelter_id,
            'is_active' => true,
        ]);

        $sos = EmergencyRequest::create(array_merge([
            'request_number' => 'DMS-SOS-2026-50001',
            'request_type' => 'SOS',
            'emergency_type' => 'Medical',
            'description' => 'Urgent trauma triage needed',
            'required_resources' => ['medical'],
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'location_name' => 'MG Road Junction',
            'shelter_id' => $campA->shelter_id,
            'organization_id' => $org->id,
            'people_affected' => 4,
            'priority' => 'critical',
            'status' => 'pending',
        ], $sosOverrides));

        return compact('org', 'otherOrg', 'campA', 'campB', 'campAdminA', 'campAdminB', 'sos');
    }

    private function createVolunteer(array $attrs): array
    {
        $vol = Volunteer::create([
            'name' => $attrs['name'],
            'phone' => $attrs['phone'] ?? '+9199000' . random_int(10000, 99999),
            'skills' => $attrs['skills'] ?? 'General Relief',
            'experience_years' => 3,
            'assigned_area' => 'Highland Heights',
            'organization_id' => $attrs['organization_id'],
            'shelter_id' => $attrs['shelter_id'] ?? null,
            'is_available' => $attrs['is_available'] ?? true,
            'assignment_status' => $attrs['assignment_status'] ?? 'available',
            'current_latitude' => $attrs['lat'] ?? null,
            'current_longitude' => $attrs['lng'] ?? null,
            'location_shared_at' => $attrs['shared_at'] ?? null,
            'created_at' => now(),
        ]);

        $code = $attrs['volunteer_code'] ?? ('VOL-2026-' . $vol->volunteer_id);
        $vol->forceFill(['volunteer_code' => $code])->save();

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

    public function test_ranks_by_fastest_road_travel_time_and_uses_road_distance_as_tie_breaker(): void
    {
        $s = $this->seedScenario([
            'emergency_type' => 'SOS',
            'description' => 'General assistance request',
            'required_resources' => [],
        ]);

        // Vol 1: Closer straight-line (12.9720, 77.5950), but road detour is 8.4 km / 18 mins
        $volDetour = $this->createVolunteer([
            'name' => 'Detour Volunteer',
            'email' => 'detour@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9720,
            'lng' => 77.5950,
            'shared_at' => now()->subMinutes(5),
        ]);

        // Vol 2: Slightly farther straight-line (12.9760, 77.6000), tied ETA 420s with Vol 3, longer road 3.5 km
        $volTiedLonger = $this->createVolunteer([
            'name' => 'Highway Tied Longer',
            'email' => 'tied.longer@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9760,
            'lng' => 77.6000,
            'shared_at' => now()->subMinutes(5),
        ]);

        // Vol 3: Same 420s ETA (7.0 min), shorter 2.8 km road distance -> MUST win tie-breaker!
        $volFastestWinner = $this->createVolunteer([
            'name' => 'Express Fastest Winner',
            'email' => 'fastest@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9790,
            'lng' => 77.6040,
            'shared_at' => now()->subMinutes(5),
        ]);

        Http::fake([
            'router.project-osrm.org/route/v1/driving/77.595000,12.972000;*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 8400, 'duration' => 1080]],
            ], 200),
            'router.project-osrm.org/route/v1/driving/77.600000,12.976000;*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 3500, 'duration' => 420]],
            ], 200),
            'router.project-osrm.org/route/v1/driving/77.604000,12.979000;*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 2800, 'duration' => 420]],
            ], 200),
        ]);

        $token = $s['campAdminA']->createToken('ca')->plainTextToken;

        $res = $this->withToken($token)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200);

        $volunteers = $res->json('volunteers');
        $this->assertCount(3, $volunteers);

        // Ranked by travel time ascending, then road distance tie-breaker
        $this->assertSame($volFastestWinner['volunteer']->volunteer_id, $volunteers[0]['volunteer_id']);
        $this->assertSame('Express Fastest Winner', $volunteers[0]['volunteer_name']);
        $this->assertSame(1, $volunteers[0]['recommendation_rank']);
        $this->assertSame(2.8, $volunteers[0]['road_distance_km']);
        $this->assertEquals(7.0, $volunteers[0]['estimated_travel_time_minutes']);
        $this->assertSame(420, $volunteers[0]['estimated_travel_time_seconds']);
        $this->assertSame('osrm', $volunteers[0]['routing_provider']);
        $this->assertSame('route_available', $volunteers[0]['route_status']);
        $this->assertEquals(12.9790, $volunteers[0]['current_location']['latitude']);

        $this->assertSame($volTiedLonger['volunteer']->volunteer_id, $volunteers[1]['volunteer_id']);
        $this->assertSame(2, $volunteers[1]['recommendation_rank']);
        $this->assertSame(3.5, $volunteers[1]['road_distance_km']);

        $this->assertSame($volDetour['volunteer']->volunteer_id, $volunteers[2]['volunteer_id']);
        $this->assertSame(3, $volunteers[2]['recommendation_rank']);
        $this->assertEquals(18.0, $volunteers[2]['estimated_travel_time_minutes']);
    }

    public function test_skill_suitability_ranks_matching_volunteer_ahead_of_unmatched_volunteer(): void
    {
        $s = $this->seedScenario([
            'emergency_type' => 'Medical Emergency',
            'required_resources' => ['medical'],
        ]);

        // Unmatched driver is faster (3 mins)
        $volDriver = $this->createVolunteer([
            'name' => 'Fast Logistics Driver',
            'email' => 'driver@example.org',
            'skills' => 'Heavy Vehicle Driving, Logistics',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9725,
            'lng' => 77.5955,
            'shared_at' => now()->subMinutes(4),
        ]);

        // Medical volunteer is 6 mins away -> MUST rank #1 because skill_match wins tier 1
        $volMedic = $this->createVolunteer([
            'name' => 'Field Trauma Nurse',
            'email' => 'medic@example.org',
            'skills' => 'Trauma Care, First Aid, Medical Triage',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9775,
            'lng' => 77.6015,
            'shared_at' => now()->subMinutes(4),
        ]);

        Http::fake([
            'router.project-osrm.org/route/v1/driving/77.595500,12.972500;*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 1200, 'duration' => 180]],
            ], 200),
            'router.project-osrm.org/route/v1/driving/77.601500,12.977500;*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 2600, 'duration' => 360]],
            ], 200),
        ]);

        $token = $s['campAdminA']->createToken('ca')->plainTextToken;
        $res = $this->withToken($token)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200);

        $volunteers = $res->json('volunteers');
        $this->assertSame($volMedic['volunteer']->volunteer_id, $volunteers[0]['volunteer_id']);
        $this->assertTrue($volunteers[0]['skill_match']);
        $this->assertContains('medical', $volunteers[0]['matched_skills']);
        $this->assertSame(1, $volunteers[0]['recommendation_rank']);

        $this->assertSame($volDriver['volunteer']->volunteer_id, $volunteers[1]['volunteer_id']);
        $this->assertFalse($volunteers[1]['skill_match']);
        $this->assertSame(2, $volunteers[1]['recommendation_rank']);
    }

    public function test_missing_and_stale_gps_use_camp_fallback_coordinates_for_road_routing(): void
    {
        $s = $this->seedScenario([
            'emergency_type' => 'SOS',
            'required_resources' => [],
        ]);

        $volMissingGps = $this->createVolunteer([
            'name' => 'Missing GPS Volunteer',
            'email' => 'missing.gps@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => null,
            'lng' => null,
            'shared_at' => null,
        ]);

        $volStaleGps = $this->createVolunteer([
            'name' => 'Stale GPS Volunteer',
            'email' => 'stale.gps@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 13.1000,
            'lng' => 77.7000,
            'shared_at' => now()->subMinutes(90),
        ]);

        // Only Camp A coordinates (77.610000, 12.985000) should be sent to OSRM
        Http::fake([
            'router.project-osrm.org/route/v1/driving/77.610000,12.985000;*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 3250, 'duration' => 540]],
            ], 200),
        ]);

        $token = $s['campAdminA']->createToken('ca')->plainTextToken;
        $res = $this->withToken($token)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200);

        $byId = collect($res->json('volunteers'))->keyBy('volunteer_id');
        $m = $byId[$volMissingGps['volunteer']->volunteer_id];
        $st = $byId[$volStaleGps['volunteer']->volunteer_id];

        $this->assertSame('camp_fallback', $m['location_source']);
        $this->assertSame(3.25, $m['road_distance_km']);
        $this->assertEquals(9.0, $m['estimated_travel_time_minutes']);
        $this->assertSame('route_available', $m['route_status']);

        $this->assertSame('camp_fallback', $st['location_source']);
        $this->assertSame(3.25, $st['road_distance_km']);
        $this->assertEquals(9.0, $st['estimated_travel_time_minutes']);

        Http::assertSent(fn (HttpClientRequest $req) => str_contains($req->url(), '77.610000,12.985000;77.594600,12.971600'));
    }

    public function test_handles_no_route_timeout_provider_failure_and_invalid_responses_without_haversine_fallback(): void
    {
        $s = $this->seedScenario([
            'emergency_type' => 'SOS',
            'required_resources' => [],
        ]);

        $volNoRoute = $this->createVolunteer([
            'name' => 'NoRoute Volunteer',
            'email' => 'noroute@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9730,
            'lng' => 77.5960,
            'shared_at' => now()->subMinutes(5),
        ]);

        $volTimeout = $this->createVolunteer([
            'name' => 'Timeout Volunteer',
            'email' => 'timeout@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9740,
            'lng' => 77.5970,
            'shared_at' => now()->subMinutes(5),
        ]);

        $volServer503 = $this->createVolunteer([
            'name' => 'Provider Down Volunteer',
            'email' => 'down@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9750,
            'lng' => 77.5980,
            'shared_at' => now()->subMinutes(5),
        ]);

        $volMalformed = $this->createVolunteer([
            'name' => 'Malformed Response Volunteer',
            'email' => 'malformed@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9760,
            'lng' => 77.5990,
            'shared_at' => now()->subMinutes(5),
        ]);

        Http::fake([
            'router.project-osrm.org/route/v1/driving/77.596000,12.973000;*' => Http::response([
                'code' => 'NoRoute',
                'routes' => [],
            ], 200),
            'router.project-osrm.org/route/v1/driving/77.597000,12.974000;*' => function () {
                throw new ConnectionException('cURL error 28: Operation timed out');
            },
            'router.project-osrm.org/route/v1/driving/77.598000,12.975000;*' => Http::response([
                'message' => 'Service unavailable',
            ], 503),
            'router.project-osrm.org/route/v1/driving/77.599000,12.976000;*' => Http::response('not-json', 200),
        ]);

        $token = $s['campAdminA']->createToken('ca')->plainTextToken;
        $res = $this->withToken($token)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200);

        $this->assertNull($res->json('recommended_volunteer'));
        $this->assertSame(0, $res->json('criteria.routable_count'));
        $this->assertSame(4, $res->json('criteria.route_unavailable_count'));

        foreach ($res->json('volunteers') as $row) {
            $this->assertSame('route_unavailable', $row['route_status']);
            $this->assertNull($row['road_distance_km']);
            $this->assertNull($row['estimated_travel_time_minutes']);
            $this->assertNull($row['estimated_travel_time_seconds']);
            $this->assertNull($row['recommendation_rank']);
            $this->assertFalse($row['is_recommended']);
        }
    }

    public function test_invalid_coordinates_are_rejected_without_calling_external_routing_provider(): void
    {
        $s = $this->seedScenario();
        $token = $s['campAdminA']->createToken('ca')->plainTextToken;

        // 1. Invalid target query coordinates rejected with 422
        $this->asToken($token)
            ->getJson('/api/v1/volunteers/nearby?lat=120.5&lng=220.4')
            ->assertStatus(422);

        // 2. Routing provider rejects invalid coordinates cleanly as route_unavailable without external call
        Http::fake();
        /** @var RoadRoutingProviderInterface $provider */
        $provider = app(RoadRoutingProviderInterface::class);
        $invalidResult = $provider->route(99.5, 77.59, 12.97, 77.59);
        $this->assertSame(RoadRouteResult::STATUS_UNAVAILABLE, $invalidResult->routeStatus);
        $this->assertSame('invalid_coordinates', $invalidResult->failureReason);
        Http::assertNothingSent();
    }

    public function test_configurable_routing_provider_url_profile_api_key_and_cache(): void
    {
        config()->set('routing.cache_ttl_seconds', 60);
        config()->set('routing.providers.osrm.base_url', 'https://custom-routing.example.internal');
        config()->set('routing.providers.osrm.profile', 'ambulance');
        config()->set('routing.providers.osrm.api_key', 'test-routing-key-99');

        Http::fake([
            'custom-routing.example.internal/route/v1/ambulance/*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 1950, 'duration' => 210]],
            ], 200),
        ]);

        /** @var RoadRoutingProviderInterface $provider */
        $provider = app(RoadRoutingProviderInterface::class);
        $first = $provider->route(12.9800, 77.6000, 12.9716, 77.5946);
        $second = $provider->route(12.9800, 77.6000, 12.9716, 77.5946);

        $this->assertTrue($first->isAvailable());
        $this->assertSame(1.95, $first->distanceKm());
        $this->assertSame(3.5, $first->travelTimeMinutes());
        $this->assertTrue($second->isAvailable());

        Http::assertSentCount(1);
        Http::assertSent(fn (HttpClientRequest $req) => $req->hasHeader('Authorization', 'Bearer test-routing-key-99')
            && str_contains($req->url(), '/route/v1/ambulance/'));
    }

    public function test_cross_camp_authorization_and_successful_volunteer_assignment(): void
    {
        $s = $this->seedScenario();

        $volCampA = $this->createVolunteer([
            'name' => 'Highland Medic',
            'email' => 'highland.medic@example.org',
            'skills' => 'Medical, Trauma',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9740,
            'lng' => 77.5960,
            'shared_at' => now()->subMinutes(3),
        ]);

        Http::fake([
            'router.project-osrm.org/route/v1/*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 1450, 'duration' => 240]],
            ], 200),
        ]);

        $campAToken = $s['campAdminA']->createToken('ca')->plainTextToken;
        $campBToken = $s['campAdminB']->createToken('cb')->plainTextToken;
        $volToken = $volCampA['user']->createToken('vol')->plainTextToken;

        // Cross-camp access denied (403)
        $this->asToken($campBToken)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(403);

        // Camp Admin A gets recommended fastest suitable volunteer
        $recRes = $this->asToken($campAToken)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200)
            ->assertJsonPath('recommended_volunteer.volunteer_id', $volCampA['volunteer']->volunteer_id)
            ->assertJsonPath('recommended_volunteer.road_distance_km', 1.45)
            ->assertJsonPath('recommended_volunteer.estimated_travel_time_minutes', 4)
            ->assertJsonPath('recommended_volunteer.route_status', 'route_available');

        $recommendedId = $recRes->json('recommended_volunteer.volunteer_id');

        // Camp Admin A approves & assigns recommended volunteer
        $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [
                'volunteer_id' => $recommendedId,
                'notes' => 'Dispatching fastest road route volunteer.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('sos_request.status', 'assigned');

        // Volunteer notification feed receives the assigned SOS
        $this->asToken($volToken)
            ->getJson('/api/volunteer/notifications?unread_only=1')
            ->assertStatus(200)
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonPath('data.notifications.0.tracking_code', $s['sos']->request_number);
    }
}
