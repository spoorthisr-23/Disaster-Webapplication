<?php

namespace Tests\Feature;

use App\Models\DisasterEvent;
use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SecurityAuthorizationHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'router.project-osrm.org/route/v1/*' => function (HttpClientRequest $request) {
                return Http::response([
                    'code' => 'Ok',
                    'routes' => [['distance' => 1500, 'duration' => 180]],
                ], 200);
            },
        ]);
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withToken($token);
    }

    private function seedSecurityEnvironment(): array
    {
        $orgA = Organization::create([
            'name' => 'Alpha Relief Hub',
            'type' => 'ngo',
            'registration_number' => 'SEC-ORG-A',
            'email' => 'orga.sec@example.org',
            'phone' => '9000010001',
            'area' => 'Bengaluru East',
            'status' => 'active',
        ]);

        $orgB = Organization::create([
            'name' => 'Beta Coast Guard',
            'type' => 'ngo',
            'registration_number' => 'SEC-ORG-B',
            'email' => 'orgb.sec@example.org',
            'phone' => '9000010002',
            'area' => 'Chennai North',
            'status' => 'active',
        ]);

        // Two camps in the SAME Org A to test intra-org cross-camp isolation
        $campA1 = Shelter::create([
            'shelter_name' => 'Alpha Camp 1',
            'camp_type' => 'relief_camp',
            'area' => 'Kadugodi',
            'latitude' => 12.9970,
            'longitude' => 77.7550,
            'capacity' => 200,
            'current_occupancy' => 40,
            'status' => 'OPEN',
            'organization_id' => $orgA->id,
        ]);

        $campA2 = Shelter::create([
            'shelter_name' => 'Alpha Camp 2',
            'camp_type' => 'relief_camp',
            'area' => 'Hoodi',
            'latitude' => 12.9910,
            'longitude' => 77.7100,
            'capacity' => 180,
            'current_occupancy' => 20,
            'status' => 'OPEN',
            'organization_id' => $orgA->id,
        ]);

        $campB = Shelter::create([
            'shelter_name' => 'Beta Camp 1',
            'camp_type' => 'relief_camp',
            'area' => 'North Harbour',
            'latitude' => 13.0827,
            'longitude' => 80.2707,
            'capacity' => 150,
            'current_occupancy' => 15,
            'status' => 'OPEN',
            'organization_id' => $orgB->id,
        ]);

        $unownedCamp = Shelter::create([
            'shelter_name' => 'Unowned Municipal Shelter',
            'camp_type' => 'shelter',
            'area' => 'Central Sector',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'capacity' => 120,
            'current_occupancy' => 10,
            'status' => 'OPEN',
            'organization_id' => null,
        ]);

        $admin = User::create([
            'name' => 'Main Admin',
            'email' => 'admin.sec@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $orgUserA = User::create([
            'name' => 'Org A Coordinator',
            'email' => 'orgusera.sec@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'organization',
            'organization_id' => $orgA->id,
            'is_active' => true,
        ]);

        $orgUserB = User::create([
            'name' => 'Org B Coordinator',
            'email' => 'orguserb.sec@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'organization',
            'organization_id' => $orgB->id,
            'is_active' => true,
        ]);

        $campAdminA1 = User::create([
            'name' => 'Camp Admin A1',
            'email' => 'campa1.sec@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA1->shelter_id,
            'is_active' => true,
        ]);

        $makeVol = function (array $attrs): array {
            $user = User::create([
                'name' => $attrs['name'],
                'email' => $attrs['email'],
                'password' => Hash::make('VolPass#123'),
                'role' => 'volunteer',
                'organization_id' => $attrs['organization_id'],
                'shelter_id' => $attrs['shelter_id'],
                'is_active' => true,
            ]);
            $vol = Volunteer::create([
                'user_id' => $user->id,
                'volunteer_code' => $attrs['code'],
                'name' => $attrs['name'],
                'phone' => $attrs['phone'],
                'skills' => $attrs['skills'] ?? 'Medical, Rescue',
                'assigned_area' => 'Bengaluru',
                'organization_id' => $attrs['organization_id'],
                'shelter_id' => $attrs['shelter_id'],
                'current_latitude' => $attrs['lat'],
                'current_longitude' => $attrs['lng'],
                'location_shared_at' => now()->subMinutes(5),
                'is_available' => true,
                'assignment_status' => 'available',
                'created_at' => now(),
            ]);
            $user->update(['volunteer_id' => $vol->volunteer_id]);

            return ['user' => $user->fresh(), 'volunteer' => $vol->fresh()];
        };

        $volA1 = $makeVol([
            'name' => 'Camp A1 Volunteer',
            'email' => 'vola1.sec@example.org',
            'code' => 'VOL-SEC-A1',
            'phone' => '+919900000001',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA1->shelter_id,
            'lat' => 12.9975,
            'lng' => 77.7555,
        ]);

        $volA2 = $makeVol([
            'name' => 'Camp A2 Same-Org Volunteer',
            'email' => 'vola2.sec@example.org',
            'code' => 'VOL-SEC-A2',
            'phone' => '+919900000002',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA2->shelter_id,
            'lat' => 12.9915,
            'lng' => 77.7105,
        ]);

        $volOrgPool = $makeVol([
            'name' => 'Org A Pool Volunteer',
            'email' => 'volpool.sec@example.org',
            'code' => 'VOL-SEC-POOL',
            'phone' => '+919900000003',
            'organization_id' => $orgA->id,
            'shelter_id' => null,
            'lat' => 12.9940,
            'lng' => 77.7300,
        ]);

        $volB = $makeVol([
            'name' => 'Org B Volunteer',
            'email' => 'volb.sec@example.org',
            'code' => 'VOL-SEC-B1',
            'phone' => '+919900000004',
            'organization_id' => $orgB->id,
            'shelter_id' => $campB->shelter_id,
            'lat' => 13.0830,
            'lng' => 80.2710,
        ]);

        $unownedVol = $makeVol([
            'name' => 'Unowned Independent Volunteer',
            'email' => 'volunowned.sec@example.org',
            'code' => 'VOL-SEC-NONE',
            'phone' => '+919900000005',
            'organization_id' => null,
            'shelter_id' => null,
            'lat' => 12.9718,
            'lng' => 77.5948,
        ]);

        $event = DisasterEvent::create([
            'title' => 'Security Audit Drill',
            'slug' => 'security-audit-drill',
            'type' => 'flood',
            'severity' => 'high',
            'status' => 'active',
            'location_name' => 'Whitefield',
        ]);

        $sosA1 = EmergencyRequest::create([
            'request_number' => 'DMS-SEC-SOS-A1',
            'disaster_event_id' => $event->id,
            'request_type' => 'SOS',
            'emergency_type' => 'Medical',
            'location_name' => 'Kadugodi Point',
            'latitude' => 12.9965,
            'longitude' => 77.7545,
            'shelter_id' => $campA1->shelter_id,
            'organization_id' => $orgA->id,
            'priority' => 'critical',
            'status' => 'pending',
        ]);

        $sosB = EmergencyRequest::create([
            'request_number' => 'DMS-SEC-SOS-B1',
            'disaster_event_id' => $event->id,
            'request_type' => 'SOS',
            'emergency_type' => 'Rescue',
            'location_name' => 'North Harbour',
            'latitude' => 13.0829,
            'longitude' => 80.2709,
            'shelter_id' => $campB->shelter_id,
            'organization_id' => $orgB->id,
            'priority' => 'high',
            'status' => 'pending',
        ]);

        $unownedSos = EmergencyRequest::create([
            'request_number' => 'DMS-SEC-SOS-NONE',
            'disaster_event_id' => $event->id,
            'request_type' => 'SOS',
            'emergency_type' => 'Food',
            'location_name' => 'Remote Outpost',
            'latitude' => 14.4644,
            'longitude' => 75.9218,
            'shelter_id' => null,
            'organization_id' => null,
            'priority' => 'high',
            'status' => 'pending',
        ]);

        $resource = Resource::create([
            'organization_id' => $orgA->id,
            'item_name' => 'First Aid Supply Box',
            'category' => 'medical',
            'quantity_available' => 100,
            'unit' => 'boxes',
            'warehouse_location' => 'Depot Alpha',
        ]);

        return compact(
            'orgA',
            'orgB',
            'campA1',
            'campA2',
            'campB',
            'unownedCamp',
            'admin',
            'orgUserA',
            'orgUserB',
            'campAdminA1',
            'volA1',
            'volA2',
            'volOrgPool',
            'volB',
            'unownedVol',
            'event',
            'sosA1',
            'sosB',
            'unownedSos',
            'resource'
        );
    }

    public function test_unauthenticated_and_non_admin_access_to_legacy_crud_routes_is_blocked_while_public_sos_remains_open(): void
    {
        $s = $this->seedSecurityEnvironment();
        $volToken = $s['volA1']['user']->createToken('vol')->plainTextToken;
        $orgToken = $s['orgUserA']->createToken('org')->plainTextToken;
        $campToken = $s['campAdminA1']->createToken('camp')->plainTextToken;
        $adminToken = $s['admin']->createToken('admin')->plainTextToken;

        $protectedGets = [
            '/api/volunteers',
            "/api/volunteers/{$s['volA1']['volunteer']->volunteer_id}",
            '/api/emergency-requests',
            "/api/emergency-requests/{$s['sosA1']->id}",
            '/api/organizations',
            "/api/organizations/{$s['orgA']->id}",
            '/api/disaster-events',
            "/api/disaster-events/{$s['event']->id}",
            '/api/shelters',
            "/api/shelters/{$s['campA1']->shelter_id}",
            '/api/resources',
            "/api/resources/{$s['resource']->resource_id}",
            '/api/distributions',
            '/api/incident-reports',
            '/api/relief-requests',
        ];

        // 1. Unauthenticated access must fail with 401 on all protected legacy routes
        foreach ($protectedGets as $uri) {
            $this->getJson($uri)->assertStatus(401);
        }

        $this->postJson('/api/volunteers', ['name' => 'Rogue'])->assertStatus(401);
        $this->putJson("/api/emergency-requests/{$s['sosA1']->id}", ['status' => 'resolved'])->assertStatus(401);
        $this->postJson('/api/shelters', ['shelter_name' => 'Rogue Shelter'])->assertStatus(401);
        $this->postJson('/api/resources', ['item_name' => 'Rogue Stock'])->assertStatus(401);
        $this->postJson('/api/organizations', ['name' => 'Rogue Org'])->assertStatus(401);
        $this->postJson('/api/disaster-events', ['title' => 'Rogue Disaster'])->assertStatus(401);

        // 2. Non-admin roles (volunteer, camp_admin, organization) must receive 403 on legacy admin CRUD routes
        foreach ([$volToken, $campToken, $orgToken] as $nonAdminToken) {
            $this->asToken($nonAdminToken)->getJson('/api/volunteers')->assertStatus(403);
            $this->asToken($nonAdminToken)->getJson('/api/emergency-requests')->assertStatus(403);
            $this->asToken($nonAdminToken)->getJson('/api/organizations')->assertStatus(403);
            $this->asToken($nonAdminToken)->getJson('/api/resources')->assertStatus(403);
            $this->asToken($nonAdminToken)->postJson('/api/shelters', ['shelter_name' => 'Blocked'])->assertStatus(403);
        }

        // 3. Main Admin retains full governance access to protected legacy routes
        $this->asToken($adminToken)->getJson('/api/volunteers')->assertStatus(200);
        $this->asToken($adminToken)->getJson('/api/emergency-requests')->assertStatus(200);
        $this->asToken($adminToken)->getJson('/api/organizations')->assertStatus(200);
        $this->asToken($adminToken)->getJson('/api/shelters')->assertStatus(200);
        $this->asToken($adminToken)->getJson('/api/resources')->assertStatus(200);

        // 4. Intentionally public SOS, tracking, offline sync, and V1 public reads remain open without login
        $legacySos = $this->flushHeaders()->postJson('/api/emergency-requests', [
            'request_type' => 'medical',
            'location_name' => 'Whitefield Main Road',
            'people_affected' => 2,
            'priority' => 'high',
            'requester_name' => 'Citizen Tester',
        ])->assertStatus(201);
        $legacyCode = $legacySos->json('tracking_code');
        $this->getJson("/api/emergency-requests/track/{$legacyCode}")->assertStatus(200);

        $v1Sos = $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'sec-public-sos-1',
            'latitude' => 12.9968,
            'longitude' => 77.7548,
            'priority' => 'critical',
            'required_resources' => ['medical'],
        ])->assertStatus(201);
        $v1Code = $v1Sos->json('data.tracking_code');
        $this->getJson("/api/v1/sos-requests/{$v1Code}")->assertStatus(200);

        $this->postJson('/api/offline-alerts/sync', [
            'messages' => [[
                'client_message_id' => 'sec-offline-001',
                'alert_type' => 'SOS',
                'message' => 'Offline distress test',
                'latitude' => 12.9960,
                'longitude' => 77.7540,
                'captured_at' => now()->toIso8601String(),
            ]],
        ])->assertStatus(200)->assertJsonPath('data.synced_count', 1);

        $this->getJson('/api/v1/disaster-events')->assertStatus(200);
        $this->getJson('/api/v1/shelters')->assertStatus(200);
    }

    public function test_nearby_volunteer_v1_endpoints_enforce_organization_and_camp_sos_isolation(): void
    {
        $s = $this->seedSecurityEnvironment();
        $orgAToken = $s['orgUserA']->createToken('oa')->plainTextToken;
        $orgBToken = $s['orgUserB']->createToken('ob')->plainTextToken;
        $campA1Token = $s['campAdminA1']->createToken('ca1')->plainTextToken;
        $adminToken = $s['admin']->createToken('adm')->plainTextToken;

        // Cross-organization SOS lookup must be forbidden (403)
        $this->asToken($orgAToken)
            ->getJson("/api/v1/volunteers/nearby?emergency_request_id={$s['sosB']->id}")
            ->assertStatus(403);
        $this->asToken($orgAToken)
            ->getJson("/api/v1/emergency-alerts/{$s['sosB']->id}/nearby-volunteers")
            ->assertStatus(403);

        // Unowned SOS (organization_id = null, shelter_id = null) must also be forbidden for Org Admin (403)
        $this->asToken($orgAToken)
            ->getJson("/api/v1/volunteers/nearby?emergency_request_id={$s['unownedSos']->id}")
            ->assertStatus(403);
        $this->asToken($orgAToken)
            ->getJson("/api/v1/emergency-alerts/{$s['unownedSos']->id}/nearby-volunteers")
            ->assertStatus(403);

        // Authorized Organization Admin gets its own org SOS and org-wide volunteers (never Org B's volunteers)
        $orgARes = $this->asToken($orgAToken)
            ->getJson("/api/v1/emergency-alerts/{$s['sosA1']->id}/nearby-volunteers?radius_km=500")
            ->assertStatus(200);
        $orgAVolIds = collect($orgARes->json('data.volunteers'))->pluck('volunteer_id')->all();
        $this->assertContains($s['volA1']['volunteer']->volunteer_id, $orgAVolIds);
        $this->assertContains($s['volA2']['volunteer']->volunteer_id, $orgAVolIds);
        $this->assertContains($s['volOrgPool']['volunteer']->volunteer_id, $orgAVolIds);
        $this->assertNotContains($s['volB']['volunteer']->volunteer_id, $orgAVolIds);
        $this->assertNotContains($s['unownedVol']['volunteer']->volunteer_id, $orgAVolIds);

        // Authorized Camp Admin & System Admin retain valid access
        $this->asToken($campA1Token)
            ->getJson("/api/v1/volunteers/nearby?emergency_request_id={$s['sosA1']->id}")
            ->assertStatus(200);
        $this->asToken($orgBToken)
            ->getJson("/api/v1/volunteers/nearby?emergency_request_id={$s['sosB']->id}")
            ->assertStatus(200);
        $this->asToken($adminToken)
            ->getJson("/api/v1/volunteers/nearby?emergency_request_id={$s['unownedSos']->id}")
            ->assertStatus(200);
    }

    public function test_assignments_endpoint_prevents_claiming_unowned_or_cross_org_records_while_preserving_admin_and_org_ops(): void
    {
        $s = $this->seedSecurityEnvironment();
        $orgAToken = $s['orgUserA']->createToken('oa')->plainTextToken;
        $adminToken = $s['admin']->createToken('adm')->plainTextToken;

        // 1. Org A cannot assign an unowned volunteer (organization_id = null) via /api/assignments or org dispatch
        $this->asToken($orgAToken)->postJson('/api/assignments', [
            'volunteer_id' => $s['unownedVol']['volunteer']->volunteer_id,
            'assignment_type' => 'emergency_request',
            'emergency_request_id' => $s['sosA1']->id,
        ])->assertStatus(403);
        $this->asToken($orgAToken)->postJson("/api/organization/sos-requests/{$s['sosA1']->id}/assign-volunteer", [
            'volunteer_id' => $s['unownedVol']['volunteer']->volunteer_id,
        ])->assertStatus(403);

        // 2. Org A cannot claim an unowned SOS (organization_id = null)
        $this->asToken($orgAToken)->postJson('/api/assignments', [
            'volunteer_id' => $s['volA1']['volunteer']->volunteer_id,
            'assignment_type' => 'emergency_request',
            'emergency_request_id' => $s['unownedSos']->id,
        ])->assertStatus(403);

        // 3. Org A cannot claim an unowned shelter (organization_id = null)
        $this->asToken($orgAToken)->postJson('/api/assignments', [
            'volunteer_id' => $s['volA1']['volunteer']->volunteer_id,
            'assignment_type' => 'relief_camp',
            'shelter_id' => $s['unownedCamp']->shelter_id,
        ])->assertStatus(403);

        // 4. Org A cannot assign cross-organization volunteer, SOS, or shelter
        $this->asToken($orgAToken)->postJson('/api/assignments', [
            'volunteer_id' => $s['volB']['volunteer']->volunteer_id,
            'assignment_type' => 'emergency_request',
            'emergency_request_id' => $s['sosA1']->id,
        ])->assertStatus(403);
        $this->asToken($orgAToken)->postJson('/api/assignments', [
            'volunteer_id' => $s['volA1']['volunteer']->volunteer_id,
            'assignment_type' => 'emergency_request',
            'emergency_request_id' => $s['sosB']->id,
        ])->assertStatus(403);
        $this->asToken($orgAToken)->postJson('/api/assignments', [
            'volunteer_id' => $s['volA1']['volunteer']->volunteer_id,
            'assignment_type' => 'relief_camp',
            'shelter_id' => $s['campB']->shelter_id,
        ])->assertStatus(403);

        // 5. Legitimate Org A assignment across its own camps/SOS succeeds (201)
        $this->asToken($orgAToken)->postJson('/api/assignments', [
            'volunteer_id' => $s['volA2']['volunteer']->volunteer_id,
            'assignment_type' => 'emergency_request',
            'emergency_request_id' => $s['sosA1']->id,
            'notes' => 'Authorized org-wide dispatch',
        ])->assertStatus(201)->assertJsonPath('data.status', 'assigned');

        // 6. Main Admin governance can legitimately assign unowned records
        $this->asToken($adminToken)->postJson('/api/assignments', [
            'volunteer_id' => $s['unownedVol']['volunteer']->volunteer_id,
            'assignment_type' => 'emergency_request',
            'emergency_request_id' => $s['unownedSos']->id,
            'notes' => 'Main Admin central governance dispatch',
        ])->assertStatus(201)->assertJsonPath('data.status', 'assigned');
    }

    public function test_camp_admin_volunteer_isolation_blocks_same_org_other_camp_volunteers_while_preserving_same_camp_and_org_admin_ops(): void
    {
        $s = $this->seedSecurityEnvironment();
        $campA1Token = $s['campAdminA1']->createToken('ca1')->plainTextToken;
        $orgAToken = $s['orgUserA']->createToken('oa')->plainTextToken;

        // Generate 6-digit PINs for volA1 (Camp A1) and volA2 (Camp A2, same Org A)
        $pinA1 = $this->asToken($s['volA1']['user']->createToken('va1')->plainTextToken)
            ->postJson('/api/volunteer/pin/regenerate')
            ->assertStatus(200)
            ->json('data.pin');

        $pinA2 = $this->asToken($s['volA2']['user']->createToken('va2')->plainTextToken)
            ->postJson('/api/volunteer/pin/regenerate')
            ->assertStatus(200)
            ->json('data.pin');

        // Camp Admin A1 CANNOT view details, verify PIN, check in, discover nearby, or assign volA2 (same org, Camp A2) or volOrgPool
        foreach ([$s['volA2']['volunteer'], $s['volOrgPool']['volunteer']] as $otherVol) {
            $this->asToken($campA1Token)
                ->getJson("/api/camp-admin/volunteers/{$otherVol->volunteer_id}")
                ->assertStatus(403);

            $this->asToken($campA1Token)
                ->postJson('/api/camp-admin/attendance/check-in', [
                    'volunteer_id' => $otherVol->volunteer_id,
                ])->assertStatus(403);

            $this->asToken($campA1Token)
                ->postJson("/api/camp-admin/sos-requests/{$s['sosA1']->id}/assign-volunteer", [
                    'volunteer_id' => $otherVol->volunteer_id,
                ])->assertStatus(403);
        }

        $this->asToken($campA1Token)
            ->postJson('/api/camp-admin/verify', [
                'volunteer_identifier' => $s['volA2']['volunteer']->volunteer_code,
                'pin' => $pinA2,
            ])->assertStatus(403);

        // Camp Admin A1 nearby discovery must list ONLY volA1, excluding same-org Camp A2 and org pool
        $campNearby = $this->asToken($campA1Token)
            ->getJson("/api/camp-admin/sos-requests/{$s['sosA1']->id}/nearby-volunteers?radius_km=500")
            ->assertStatus(200);
        $campNearbyIds = collect($campNearby->json('volunteers'))->pluck('volunteer_id')->all();
        $this->assertSame([$s['volA1']['volunteer']->volunteer_id], $campNearbyIds);

        // Camp Admin A1 valid same-camp operations (view, PIN verify, assign to SOS) all succeed
        $this->asToken($campA1Token)
            ->getJson("/api/camp-admin/volunteers/{$s['volA1']['volunteer']->volunteer_id}")
            ->assertStatus(200)
            ->assertJsonPath('volunteer.volunteer_code', 'VOL-SEC-A1');

        $this->asToken($campA1Token)
            ->postJson('/api/camp-admin/verify', [
                'volunteer_identifier' => $s['volA1']['volunteer']->volunteer_code,
                'pin' => $pinA1,
            ])->assertStatus(200);

        $this->asToken($campA1Token)
            ->postJson("/api/camp-admin/sos-requests/{$s['sosA1']->id}/assign-volunteer", [
                'volunteer_id' => $s['volA1']['volunteer']->volunteer_id,
                'notes' => 'Same-camp authorized dispatch',
            ])->assertStatus(201);

        // Organization Admin A retains legitimate organization-wide volunteer management (can view & assign Camp A2 volunteer)
        $this->asToken($orgAToken)
            ->getJson("/api/organization/volunteers/{$s['volA2']['volunteer']->volunteer_id}")
            ->assertStatus(200);
        $this->asToken($orgAToken)
            ->getJson("/api/organization/sos-requests/{$s['sosA1']->id}/nearby-volunteers?radius_km=500")
            ->assertStatus(200);
    }
}
