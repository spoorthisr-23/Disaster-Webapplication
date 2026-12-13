<?php

namespace Tests\Feature;

use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase4NearbyVolunteerIdentificationTest extends TestCase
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
                    $meters = max(150.0, round($dist * 111000 * 1.25, 1));
                    $seconds = max(30.0, round($meters / 8.5, 1));

                    return Http::response([
                        'code' => 'Ok',
                        'routes' => [['distance' => $meters, 'duration' => $seconds]],
                    ], 200);
                }

                return Http::response(['code' => 'NoRoute', 'routes' => []], 200);
            },
        ]);
    }

    private function seedPhase4Scenario(): array
    {
        $org = Organization::create([
            'name' => 'Red Cross Field Ops',
            'type' => 'ngo',
            'registration_number' => 'RC-PH4-01',
            'email' => 'orgph4@example.org',
            'phone' => '9000040000',
            'area' => 'Bengaluru',
            'status' => 'active',
        ]);

        $otherOrg = Organization::create([
            'name' => 'Coast Guard Volunteers',
            'type' => 'ngo',
            'registration_number' => 'CG-PH4-02',
            'email' => 'cgph4@example.org',
            'phone' => '9000040001',
            'area' => 'Chennai',
            'status' => 'active',
        ]);

        // Camp A: Highland Heights (near target SOS at 12.9716, 77.5946)
        $campA = Shelter::create([
            'shelter_name' => 'Highland Heights Recreation Center',
            'camp_type' => 'relief_camp',
            'area' => 'Highland Heights',
            'latitude' => 12.9800,
            'longitude' => 77.6000, // ~1.10 km from SOS
            'capacity' => 300,
            'current_occupancy' => 80,
            'status' => 'OPEN',
            'organization_id' => $org->id,
            'has_food' => true,
            'has_water' => true,
            'has_medical' => true,
        ]);

        // Camp B: Far North District (different org / camp)
        $campB = Shelter::create([
            'shelter_name' => 'North District Community Hall',
            'camp_type' => 'relief_camp',
            'area' => 'North District',
            'latitude' => 13.1143,
            'longitude' => 80.2400,
            'capacity' => 250,
            'current_occupancy' => 40,
            'status' => 'OPEN',
            'organization_id' => $otherOrg->id,
        ]);

        $admin = User::create([
            'name' => 'Main Admin',
            'email' => 'admin.ph4@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $orgUser = User::create([
            'name' => 'Org Coordinator',
            'email' => 'org.ph4@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'organization',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);

        $campAdminA = User::create([
            'name' => 'Camp Admin Highland',
            'email' => 'campa.ph4@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $org->id,
            'shelter_id' => $campA->shelter_id,
            'is_active' => true,
        ]);

        $campAdminB = User::create([
            'name' => 'Camp Admin North',
            'email' => 'campb.ph4@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_head',
            'organization_id' => $otherOrg->id,
            'shelter_id' => $campB->shelter_id,
            'is_active' => true,
        ]);

        // Helper to create Volunteer + User cleanly
        $makeVol = function (array $attrs) use ($org): array {
            $user = User::create([
                'name' => $attrs['name'],
                'email' => $attrs['email'],
                'password' => Hash::make('VolPass#123'),
                'role' => 'volunteer',
                'organization_id' => $attrs['organization_id'] ?? $org->id,
                'shelter_id' => $attrs['shelter_id'] ?? null,
                'is_active' => $attrs['user_active'] ?? true,
            ]);
            $vol = Volunteer::create([
                'user_id' => $user->id,
                'volunteer_code' => $attrs['volunteer_code'],
                'name' => $attrs['name'],
                'phone' => $attrs['phone'] ?? '+919876543210',
                'skills' => $attrs['skills'] ?? 'General Relief',
                'experience_years' => 3,
                'assigned_area' => 'Bengaluru',
                'organization_id' => $attrs['organization_id'] ?? $org->id,
                'shelter_id' => $attrs['shelter_id'] ?? null,
                'current_latitude' => $attrs['lat'] ?? null,
                'current_longitude' => $attrs['lng'] ?? null,
                'location_shared_at' => $attrs['shared_at'] ?? null,
                'is_available' => $attrs['is_available'] ?? true,
                'assignment_status' => $attrs['assignment_status'] ?? 'available',
                'created_at' => now(),
            ]);
            $user->update(['volunteer_id' => $vol->volunteer_id]);

            return ['user' => $user->fresh(), 'volunteer' => $vol->fresh()];
        };

        // 1. Closest volunteer with FRESH live GPS (~0.35 km from 12.9716, 77.5946)
        $volFresh = $makeVol([
            'name' => 'Volunteer Fresh GPS',
            'email' => 'vol.fresh@example.org',
            'volunteer_code' => 'VOL-2026-4001',
            'skills' => 'First Aid, Medical Rescue',
            'shelter_id' => $campA->shelter_id,
            'lat' => 12.9740,
            'lng' => 77.5968,
            'shared_at' => now()->subMinutes(10),
        ]);

        // 2. Volunteer with OUTDATED GPS (90 min old, far GPS) -> falls back to Camp A (~1.10 km)
        $volStaleFallback = $makeVol([
            'name' => 'Volunteer Stale Fallback',
            'email' => 'vol.stale@example.org',
            'volunteer_code' => 'VOL-2026-4002',
            'skills' => 'Rescue, Boat',
            'shelter_id' => $campA->shelter_id,
            'lat' => 13.0500, // old far coordinate (~9 km)
            'lng' => 77.6500,
            'shared_at' => now()->subMinutes(90),
        ]);

        // 3. Volunteer with MISSING GPS -> falls back to Camp A (~1.10 km)
        $volMissingFallback = $makeVol([
            'name' => 'Volunteer Missing GPS Fallback',
            'email' => 'vol.missing@example.org',
            'volunteer_code' => 'VOL-2026-4003',
            'skills' => 'Food Distribution',
            'shelter_id' => $campA->shelter_id,
            'lat' => null,
            'lng' => null,
            'shared_at' => null,
        ]);

        // 4. Volunteer with MISSING GPS AND NO CAMP -> excluded (missing coordinates)
        $volNoCoords = $makeVol([
            'name' => 'Volunteer No Coords',
            'email' => 'vol.nocoords@example.org',
            'volunteer_code' => 'VOL-2026-4004',
            'shelter_id' => null,
            'lat' => null,
            'lng' => null,
            'shared_at' => null,
        ]);

        // 5. Volunteer with STALE GPS AND NO CAMP -> excluded (outdated without camp)
        $volStaleNoCamp = $makeVol([
            'name' => 'Volunteer Stale No Camp',
            'email' => 'vol.stalenocamp@example.org',
            'volunteer_code' => 'VOL-2026-4005',
            'shelter_id' => null,
            'lat' => 12.9720,
            'lng' => 77.5950,
            'shared_at' => now()->subHours(3),
        ]);

        // 6. Unavailable volunteer right next to SOS -> excluded (is_available = false)
        $volUnavailable = $makeVol([
            'name' => 'Volunteer Unavailable',
            'email' => 'vol.unavail@example.org',
            'volunteer_code' => 'VOL-2026-4006',
            'shelter_id' => $campA->shelter_id,
            'lat' => 12.9717,
            'lng' => 77.5947,
            'shared_at' => now()->subMinutes(2),
            'is_available' => false,
            'assignment_status' => 'offline',
        ]);

        // 7. Busy volunteer with active emergency assignment -> excluded
        $volBusy = $makeVol([
            'name' => 'Volunteer Busy Active SOS',
            'email' => 'vol.busy@example.org',
            'volunteer_code' => 'VOL-2026-4007',
            'shelter_id' => $campA->shelter_id,
            'lat' => 12.9718,
            'lng' => 77.5948,
            'shared_at' => now()->subMinutes(1),
            'is_available' => true,
            'assignment_status' => 'available',
        ]);

        $otherSos = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-88001',
            'request_type' => 'SOS',
            'description' => 'Existing rescue in progress',
            'latitude' => 12.9600,
            'longitude' => 77.5800,
            'shelter_id' => $campA->shelter_id,
            'organization_id' => $org->id,
            'priority' => 'high',
            'status' => 'assigned',
        ]);

        VolunteerAssignment::create([
            'volunteer_id' => $volBusy['volunteer']->volunteer_id,
            'emergency_request_id' => $otherSos->id,
            'assigned_by' => $admin->id,
            'assignment_type' => 'emergency_request',
            'status' => 'in_progress',
            'assigned_at' => now()->subMinutes(15),
        ]);

        // 8. Deactivated volunteer account -> excluded
        $volDeactivated = $makeVol([
            'name' => 'Volunteer Deactivated',
            'email' => 'vol.deact@example.org',
            'volunteer_code' => 'VOL-2026-4008',
            'shelter_id' => $campA->shelter_id,
            'lat' => 12.9719,
            'lng' => 77.5949,
            'shared_at' => now()->subMinutes(3),
            'user_active' => false,
        ]);

        // 9. Distant Camp B volunteer (> 280 km away, different org)
        $volCampB = $makeVol([
            'name' => 'Volunteer Far Chennai',
            'email' => 'vol.campb@example.org',
            'volunteer_code' => 'VOL-2026-4009',
            'organization_id' => $otherOrg->id,
            'shelter_id' => $campB->shelter_id,
            'lat' => 13.1145,
            'lng' => 80.2405,
            'shared_at' => now()->subMinutes(5),
        ]);

        $sos = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-99001',
            'client_message_id' => 'ph4-sos-001',
            'request_type' => 'SOS',
            'emergency_type' => 'Medical Emergency',
            'description' => 'Trapped family needs medical evac',
            'location_name' => 'MG Road Junction, Bengaluru',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'shelter_id' => $campA->shelter_id,
            'organization_id' => $org->id,
            'people_affected' => 3,
            'required_resources' => ['medical', 'water'],
            'priority' => 'critical',
            'status' => 'pending',
            'source' => 'android_sos',
        ]);

        return compact(
            'org',
            'otherOrg',
            'campA',
            'campB',
            'admin',
            'orgUser',
            'campAdminA',
            'campAdminB',
            'volFresh',
            'volStaleFallback',
            'volMissingFallback',
            'volNoCoords',
            'volStaleNoCamp',
            'volUnavailable',
            'volBusy',
            'volDeactivated',
            'volCampB',
            'sos'
        );
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_nearby_volunteer_identification_handles_fresh_gps_camp_fallback_exclusions_and_freshness_config(): void
    {
        $s = $this->seedPhase4Scenario();
        $campAdminToken = $s['campAdminA']->createToken('ca')->plainTextToken;

        // Default 30-min freshness threshold
        $res = $this->asToken($campAdminToken)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200);

        $volunteers = $res->json('volunteers');
        $this->assertCount(3, $volunteers);

        // Closest should be Fresh Live GPS volunteer
        $this->assertSame($s['volFresh']['volunteer']->volunteer_id, $volunteers[0]['volunteer_id']);
        $this->assertSame('live_gps', $volunteers[0]['location_source']);
        $this->assertSame('fresh', $volunteers[0]['gps_status']);
        $this->assertTrue($volunteers[0]['is_recommended']);
        $this->assertSame($s['volFresh']['volunteer']->volunteer_id, $res->json('recommended_volunteer.volunteer_id'));

        // Outdated GPS & Missing GPS volunteers fall back to Camp A coordinates
        $byId = collect($volunteers)->keyBy('volunteer_id');
        $this->assertSame('camp_fallback', $byId[$s['volStaleFallback']['volunteer']->volunteer_id]['location_source']);
        $this->assertSame('outdated', $byId[$s['volStaleFallback']['volunteer']->volunteer_id]['gps_status']);
        $this->assertEqualsWithDelta(12.98, $byId[$s['volStaleFallback']['volunteer']->volunteer_id]['effective_location']['latitude'], 0.0001);

        $this->assertSame('camp_fallback', $byId[$s['volMissingFallback']['volunteer']->volunteer_id]['location_source']);
        $this->assertSame('missing', $byId[$s['volMissingFallback']['volunteer']->volunteer_id]['gps_status']);

        // Exclusion counters on Camp Admin strictly enforce camp-level volunteer isolation (only Camp A volunteers)
        $criteria = $res->json('criteria');
        $this->assertSame(30, $criteria['freshness_minutes']);
        $this->assertSame(3, $criteria['excluded_unavailable']);
        $this->assertSame(0, $criteria['excluded_missing_coordinates']);
        $this->assertSame(0, $criteria['excluded_outdated_without_camp']);

        // Organization Admin endpoint evaluates organization-wide pool including unassigned no-camp volunteers
        $orgToken = $s['orgUser']->createToken('org')->plainTextToken;
        $orgRes = $this->asToken($orgToken)
            ->getJson("/api/organization/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200);
        $orgCriteria = $orgRes->json('criteria');
        $this->assertSame(3, $orgCriteria['excluded_unavailable']);
        $this->assertSame(1, $orgCriteria['excluded_missing_coordinates']);
        $this->assertSame(1, $orgCriteria['excluded_outdated_without_camp']);

        // Configurable freshness_minutes query override: set to 120 min so 90-min-old GPS becomes fresh live_gps!
        $overrideRes = $this->asToken($orgToken)
            ->getJson("/api/organization/sos-requests/{$s['sos']->id}/nearby-volunteers?freshness_minutes=120")
            ->assertStatus(200);
        $overrideById = collect($overrideRes->json('volunteers'))->keyBy('volunteer_id');
        $this->assertSame('live_gps', $overrideById[$s['volStaleFallback']['volunteer']->volunteer_id]['location_source']);
        $this->assertSame('fresh', $overrideById[$s['volStaleFallback']['volunteer']->volunteer_id]['gps_status']);
        // volStaleNoCamp (180m old) remains excluded at 120m threshold
        $this->assertSame(1, $overrideRes->json('criteria.excluded_outdated_without_camp'));

        // Config file override (`config/disaster.php`) also changes behavior
        config()->set('disaster.volunteer_location_freshness_minutes', 5);
        $tightRes = $this->asToken($campAdminToken)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200);
        $tightById = collect($tightRes->json('volunteers'))->keyBy('volunteer_id');
        // 10-min-old GPS falls back to camp when config freshness is 5 minutes
        $this->assertSame('camp_fallback', $tightById[$s['volFresh']['volunteer']->volunteer_id]['location_source']);
        $this->assertSame('outdated', $tightById[$s['volFresh']['volunteer']->volunteer_id]['gps_status']);
    }

    public function test_camp_admin_approves_assignment_volunteer_receives_location_notification_and_starts_duty(): void
    {
        $s = $this->seedPhase4Scenario();
        $campAdminToken = $s['campAdminA']->createToken('ca')->plainTextToken;
        $volToken = $s['volFresh']['user']->createToken('vol')->plainTextToken;

        // 1. Camp Admin identifies recommended volunteer & approves assignment
        $recRes = $this->asToken($campAdminToken)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200);
        $recommendedId = $recRes->json('recommended_volunteer.volunteer_id');
        $this->assertSame($s['volFresh']['volunteer']->volunteer_id, $recommendedId);

        $assignRes = $this->asToken($campAdminToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [
                'volunteer_id' => $recommendedId,
                'notes' => 'Proceed immediately with trauma kit.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('sos_request.status', 'assigned');

        $assignmentId = $assignRes->json('assignment.id');
        $this->assertNotNull($assignmentId);

        // Double assignment to same SOS rejected (409)
        $this->asToken($campAdminToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [
                'volunteer_id' => $s['volMissingFallback']['volunteer']->volunteer_id,
            ])
            ->assertStatus(409);

        // 2. Volunteer receives persistent duty notification with affected person's GPS coordinates & navigation URL
        $notifRes = $this->asToken($volToken)
            ->getJson('/api/volunteer/notifications?unread_only=1')
            ->assertStatus(200)
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonPath('data.notifications.0.event', 'volunteer_duty_assigned')
            ->assertJsonPath('data.notifications.0.tracking_code', $s['sos']->request_number)
            ->assertJsonPath('data.notifications.0.location_name', 'MG Road Junction, Bengaluru');

        $notif = $notifRes->json('data.notifications.0');
        $this->assertEqualsWithDelta(12.9716, (float) $notif['latitude'], 0.0001);
        $this->assertEqualsWithDelta(77.5946, (float) $notif['longitude'], 0.0001);
        $this->assertStringContainsString('12.9716', (string) $notif['navigation_url']);

        // Mark notification read
        $this->asToken($volToken)
            ->postJson("/api/volunteer/notifications/{$notif['id']}/read")
            ->assertStatus(200)
            ->assertJsonPath('data.unread_count', 0);

        // Assignment list also includes full location & navigation details
        $this->asToken($volToken)
            ->getJson('/api/volunteer/assignments')
            ->assertStatus(200)
            ->assertJsonPath('data.0.emergency_request.location_name', 'MG Road Junction, Bengaluru')
            ->assertJsonPath('data.0.emergency_request.required_resources.0', 'medical');

        // 3. Volunteer navigates to location and starts duty -> SOS transitions to in_progress
        $this->asToken($volToken)
            ->postJson("/api/volunteer/assignments/{$assignmentId}/start-duty", [
                'note' => 'Arrived at MG Road Junction, rendering first aid.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.emergency_request.status', 'in_progress');

        // Public SOS tracking reflects live in_progress status
        $this->getJson("/api/v1/sos-requests/{$s['sos']->request_number}")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'in_progress');
    }

    public function test_nearby_volunteers_role_isolation_v1_endpoints_and_error_guards(): void
    {
        $s = $this->seedPhase4Scenario();
        $adminToken = $s['admin']->createToken('ad')->plainTextToken;
        $orgToken = $s['orgUser']->createToken('og')->plainTextToken;
        $campBToken = $s['campAdminB']->createToken('cb')->plainTextToken;
        $volToken = $s['volFresh']['user']->createToken('vl')->plainTextToken;

        // 401 unauthenticated, 403 for volunteer role
        $this->getJson('/api/v1/volunteers/nearby?lat=12.97&lng=77.59')->assertStatus(401);
        $this->asToken($volToken)->getJson('/api/v1/volunteers/nearby?lat=12.97&lng=77.59')->assertStatus(403);

        // Camp Admin B cannot query Camp A's SOS or assign to Camp A's SOS (403)
        $this->asToken($campBToken)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(403);
        $this->asToken($campBToken)
            ->getJson("/api/v1/emergency-alerts/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(403);
        $this->asToken($campBToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [
                'volunteer_id' => $s['volFresh']['volunteer']->volunteer_id,
            ])
            ->assertStatus(403);

        // Camp Admin A cannot assign Camp B volunteer to Camp A SOS (403)
        $campAToken = $s['campAdminA']->createToken('ca')->plainTextToken;
        $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [
                'volunteer_id' => $s['volCampB']['volunteer']->volunteer_id,
            ])
            ->assertStatus(403);

        // V1 endpoints: Admin sees all within radius (radius_km=500 includes Camp B volunteer too)
        $v1Res = $this->asToken($adminToken)
            ->getJson("/api/v1/volunteers/nearby?emergency_request_id={$s['sos']->id}&radius_km=500")
            ->assertStatus(200)
            ->assertJsonPath('success', true);
        $this->assertCount(4, $v1Res->json('data.volunteers'));

        // Organization endpoint strictly excludes otherOrg's Camp B volunteer even with 500km radius
        $orgRes = $this->asToken($orgToken)
            ->getJson("/api/v1/emergency-alerts/{$s['sos']->id}/nearby-volunteers?radius_km=500")
            ->assertStatus(200)
            ->assertJsonPath('success', true);
        $this->assertCount(3, $orgRes->json('data.volunteers'));

        // Missing coordinates on SOS returns 422
        $noCoordSos = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-99002',
            'request_type' => 'SOS',
            'shelter_id' => $s['campA']->shelter_id,
            'priority' => 'high',
            'status' => 'pending',
        ]);
        $this->asToken($campAToken)
            ->getJson("/api/camp-admin/sos-requests/{$noCoordSos->id}/nearby-volunteers")
            ->assertStatus(422);

        // Missing lat/lng and missing emergency_request_id on /v1/volunteers/nearby returns 422
        $this->asToken($adminToken)
            ->getJson('/api/v1/volunteers/nearby')
            ->assertStatus(422);
    }
}
