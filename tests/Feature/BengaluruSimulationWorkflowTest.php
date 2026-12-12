<?php

namespace Tests\Feature;

use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use App\Notifications\VolunteerDutyAssignedNotification;
use Database\Seeders\BengaluruSimulationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BengaluruSimulationWorkflowTest extends TestCase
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
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withToken($token);
    }

    private function seedActorsAndSimulation(): array
    {
        // Create an unrelated non-simulation camp & volunteer to prove production data is preserved untouched
        $org = Organization::create([
            'id' => 1,
            'name' => 'International Red Cross Relief Hub',
            'type' => 'ngo',
            'registration_number' => 'NGO-2026-RED-CROSS',
            'email' => 'contact@redcross-relief.org',
            'phone' => '+91-9876543210',
            'area' => 'Eastern Coastal District',
            'status' => 'active',
        ]);

        $prodCamp = Shelter::create([
            'shelter_name' => 'North District Community Hall',
            'area' => 'North District',
            'latitude' => 13.1143,
            'longitude' => 80.2400,
            'capacity' => 300,
            'current_occupancy' => 150,
            'status' => 'OPEN',
            'is_simulation' => false,
            'organization_id' => $org->id,
        ]);

        $admin = User::create([
            'name' => 'HQ Admin',
            'email' => 'admin@disaster-relief.org',
            'password' => Hash::make('Admin@123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $orgUser = User::create([
            'name' => 'Org Coordinator',
            'email' => 'coordinator@redcross.org',
            'password' => Hash::make('Redcross@123'),
            'role' => 'organization',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);

        $otherOrg = Organization::create([
            'name' => 'Unrelated Relief Org',
            'type' => 'ngo',
            'registration_number' => 'NGO-OTHER-09',
            'email' => 'other@org.org',
            'phone' => '+91-9000000099',
            'area' => 'South Zone',
            'status' => 'active',
        ]);

        $otherOrgUser = User::create([
            'name' => 'Other Org Admin',
            'email' => 'other.coord@org.org',
            'password' => Hash::make('Other@123'),
            'role' => 'organization',
            'organization_id' => $otherOrg->id,
            'is_active' => true,
        ]);

        $this->seed(BengaluruSimulationSeeder::class);
        // Run seeder a second time to verify strict idempotency (zero duplicates, prod untouched)
        $this->seed(BengaluruSimulationSeeder::class);

        return compact('org', 'prodCamp', 'admin', 'orgUser', 'otherOrgUser');
    }

    public function test_bengaluru_simulation_seeder_creates_exact_idempotent_camps_sos_volunteers_and_preserves_prod(): void
    {
        $actors = $this->seedActorsAndSimulation();

        // Production camp preserved untouched
        $this->assertDatabaseHas('shelters', [
            'shelter_id' => $actors['prodCamp']->shelter_id,
            'shelter_name' => 'North District Community Hall',
            'capacity' => 300,
            'current_occupancy' => 150,
            'is_simulation' => false,
        ]);

        // Exactly 3 simulation camps with exact capacity & available capacity
        $simCamps = Shelter::where('is_simulation', true)->orderBy('simulation_code')->get()->keyBy('simulation_code');
        $this->assertCount(3, $simCamps);

        $this->assertSame(150, $simCamps['CAMP-01']->capacity);
        $this->assertSame(45, $simCamps['CAMP-01']->current_occupancy);
        $this->assertSame(105, $simCamps['CAMP-01']->capacity - $simCamps['CAMP-01']->current_occupancy);
        $this->assertSame('Kadugodi', $simCamps['CAMP-01']->area);
        $this->assertSame('OPEN', $simCamps['CAMP-01']->status);

        $this->assertSame(120, $simCamps['CAMP-02']->capacity);
        $this->assertSame(30, $simCamps['CAMP-02']->current_occupancy);
        $this->assertSame(90, $simCamps['CAMP-02']->capacity - $simCamps['CAMP-02']->current_occupancy);
        $this->assertSame('Hoodi', $simCamps['CAMP-02']->area);

        $this->assertSame(100, $simCamps['CAMP-03']->capacity);
        $this->assertSame(25, $simCamps['CAMP-03']->current_occupancy);
        $this->assertSame(75, $simCamps['CAMP-03']->capacity - $simCamps['CAMP-03']->current_occupancy);
        $this->assertSame('Varthur', $simCamps['CAMP-03']->area);

        // Exactly 5 simulation SOS requests, SOS-001 has medical + water
        $simSos = EmergencyRequest::where('is_simulation', true)->orderBy('simulation_code')->get()->keyBy('simulation_code');
        $this->assertCount(5, $simSos);
        $this->assertSame(['medical', 'water'], $simSos['SOS-001']->required_resources);

        // Exactly 9 simulation volunteers VOL-001..VOL-009, and VOL-010 does NOT exist
        $simVols = Volunteer::where('is_simulation', true)->orderBy('volunteer_code')->get()->keyBy('volunteer_code');
        $this->assertCount(9, $simVols);
        foreach (range(1, 9) as $n) {
            $code = sprintf('VOL-%03d', $n);
            $this->assertTrue($simVols->has($code), "Missing {$code}");
            $this->assertTrue($simVols[$code]->is_available);
        }
        $this->assertFalse(Volunteer::where('volunteer_code', 'VOL-010')->exists());
    }

    public function test_scenario_checks_osrm_routing_vol010_missing_and_multi_volunteer_team_dispatch(): void
    {
        $actors = $this->seedActorsAndSimulation();
        $simCamps = Shelter::where('is_simulation', true)->get()->keyBy('simulation_code');
        $simSos = EmergencyRequest::where('is_simulation', true)->get()->keyBy('simulation_code');
        $simVols = Volunteer::where('is_simulation', true)->get()->keyBy('volunteer_code');

        Http::fake([
            'router.project-osrm.org/route/v1/driving/*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 3200, 'duration' => 420]],
            ], 200),
        ]);

        $adminToken = $actors['admin']->createToken('admin')->plainTextToken;
        $orgToken = $actors['orgUser']->createToken('org')->plainTextToken;

        // 1. Admin Bengaluru simulation snapshot reports 3 camps, 5 SOS, 9 volunteers, VOL-010 missing + scenario checks
        $simSnap = $this->asToken($adminToken)
            ->getJson('/api/admin/simulation/bengaluru')
            ->assertStatus(200)
            ->assertJsonPath('summary.camps_count', 3)
            ->assertJsonPath('summary.total_available_capacity', 270)
            ->assertJsonPath('summary.sos_count', 5)
            ->assertJsonPath('summary.volunteers_count', 9)
            ->assertJsonPath('vol010_investigation.exists', false)
            ->assertJsonPath('vol010_investigation.created_silently', false);

        $checksBySos = collect($simSnap->json('scenario_checks'))->keyBy('sos_code');
        $this->assertTrue($checksBySos['SOS-001']['passed']);
        $this->assertEquals(3.2, $checksBySos['SOS-001']['road_distance_km']);
        $this->assertEquals(7.0, $checksBySos['SOS-001']['estimated_travel_time_minutes']);
        $this->assertSame('live_gps', $checksBySos['SOS-001']['gps_source']);

        // SOS-002 -> VOL-010 fails cleanly and recommends an eligible alternative
        $this->assertFalse($checksBySos['SOS-002']['passed']);
        $this->assertFalse($checksBySos['SOS-002']['checks']['volunteer_exists']);
        $this->assertNotNull($checksBySos['SOS-002']['recommended_alternative']);

        // 2. Camp Admin CAMP-01 dispatches MULTIPLE volunteers to SOS-001 (medical + water)
        $camp1Admin = User::where('email', 'sim.camp01@disaster-relief.org')->firstOrFail();
        $camp2Admin = User::where('email', 'sim.camp02@disaster-relief.org')->firstOrFail();
        $camp1Token = $camp1Admin->createToken('c1')->plainTextToken;
        $camp2Token = $camp2Admin->createToken('c2')->plainTextToken;

        // Assign VOL-003 for medical
        $assignMedical = $this->asToken($camp1Token)
            ->postJson("/api/camp-admin/sos-requests/{$simSos['SOS-001']->id}/assign-volunteer", [
                'volunteer_id' => $simVols['VOL-003']->volunteer_id,
                'assistance_category' => 'medical',
                'notes' => 'Provide emergency triage in Whitefield',
            ])
            ->assertStatus(201)
            ->assertJsonPath('assignment.assistance_category', 'medical')
            ->assertJsonPath('sos_request.status', 'assigned');

        $medAssignmentId = (int) $assignMedical->json('assignment.id');

        // Assigning the SAME volunteer (VOL-003) again to SOS-001 -> 409 Conflict
        $this->asToken($camp1Token)
            ->postJson("/api/camp-admin/sos-requests/{$simSos['SOS-001']->id}/assign-volunteer", [
                'volunteer_id' => $simVols['VOL-003']->volunteer_id,
                'assistance_category' => 'water',
            ])
            ->assertStatus(409);

        // Assigning another volunteer to the ALREADY-COVERED 'medical' category -> 409 Conflict
        $this->asToken($camp1Token)
            ->postJson("/api/camp-admin/sos-requests/{$simSos['SOS-001']->id}/assign-volunteer", [
                'volunteer_id' => $simVols['VOL-004']->volunteer_id,
                'assistance_category' => 'medical',
            ])
            ->assertStatus(409);

        // Assign VOL-004 for water (multi-volunteer team on SOS-001!)
        $assignWater = $this->asToken($camp1Token)
            ->postJson("/api/camp-admin/sos-requests/{$simSos['SOS-001']->id}/assign-volunteer", [
                'volunteer_id' => $simVols['VOL-004']->volunteer_id,
                'assistance_category' => 'water',
                'notes' => 'Deliver drinking water packs to Whitefield sector',
            ])
            ->assertStatus(201)
            ->assertJsonPath('assignment.assistance_category', 'water')
            ->assertJsonCount(2, 'sos_request.assigned_volunteers')
            ->assertJsonPath('sos_request.assistance_fulfillment.all_categories_fulfilled', false);

        $waterAssignmentId = (int) $assignWater->json('assignment.id');

        // Both assigned volunteers received VolunteerDutyAssignedNotification with victim GPS & category
        $vol3User = $simVols['VOL-003']->user;
        $vol4User = $simVols['VOL-004']->user;
        $this->assertSame(1, $vol3User->notifications()->where('type', VolunteerDutyAssignedNotification::class)->count());
        $this->assertSame(1, $vol4User->notifications()->where('type', VolunteerDutyAssignedNotification::class)->count());

        $vol3Token = $vol3User->createToken('v3')->plainTextToken;
        $vol4Token = $vol4User->createToken('v4')->plainTextToken;

        // VOL-003 accepts, starts duty, and completes 'medical' ONLY -> SOS-001 must NOT become resolved yet!
        $this->asToken($vol3Token)->patchJson("/api/assignments/{$medAssignmentId}/accept")->assertStatus(200);
        $this->asToken($vol3Token)->postJson("/api/volunteer/assignments/{$medAssignmentId}/start-duty")->assertStatus(200);
        $this->asToken($vol3Token)->patchJson("/api/assignments/{$medAssignmentId}/status", [
            'status' => 'completed',
            'note' => 'Medical triage finished',
        ])->assertStatus(200);

        $this->assertDatabaseHas('emergency_requests', [
            'id' => $simSos['SOS-001']->id,
            'status' => 'in_progress', // stays open until water volunteer completes!
        ]);

        // VOL-004 accepts, starts duty, and completes 'water' -> NOW SOS-001 resolves!
        $this->asToken($vol4Token)->patchJson("/api/assignments/{$waterAssignmentId}/accept")->assertStatus(200);
        $this->asToken($vol4Token)->postJson("/api/volunteer/assignments/{$waterAssignmentId}/start-duty")->assertStatus(200);
        $this->asToken($vol4Token)->patchJson("/api/assignments/{$waterAssignmentId}/status", [
            'status' => 'completed',
            'note' => 'Water supply delivered',
        ])->assertStatus(200);

        $this->assertDatabaseHas('emergency_requests', [
            'id' => $simSos['SOS-001']->id,
            'status' => 'resolved',
        ]);

        // 3. Verify Camp Admin strict camp isolation (CAMP-02 admin cannot touch CAMP-01 SOS; sees only CAMP-02 in sim endpoint)
        $this->asToken($camp2Token)
            ->getJson('/api/camp-admin/simulation/bengaluru')
            ->assertStatus(200)
            ->assertJsonPath('summary.camps_count', 1)
            ->assertJsonPath('camps.0.simulation_code', 'CAMP-02');

        $this->asToken($camp2Token)
            ->getJson("/api/camp-admin/sos-requests/{$simSos['SOS-002']->id}/nearby-volunteers")
            ->assertStatus(403);

        // 4. Verify Organization Admin isolation & SOS coordination access
        $this->asToken($orgToken)
            ->getJson('/api/organization/simulation/bengaluru')
            ->assertStatus(200)
            ->assertJsonPath('summary.camps_count', 3)
            ->assertJsonPath('summary.sos_count', 5);

        $otherOrgToken = $actors['otherOrgUser']->createToken('otherOrg')->plainTextToken;
        $this->asToken($otherOrgToken)
            ->getJson('/api/organization/simulation/bengaluru')
            ->assertStatus(200)
            ->assertJsonPath('summary.camps_count', 0);

        $this->asToken($otherOrgToken)
            ->getJson("/api/organization/sos-requests/{$simSos['SOS-002']->id}/nearby-volunteers")
            ->assertStatus(403);

        // 5. Verify Volunteers cannot access Admin/Org/Camp portals (403)
        $this->asToken($vol3Token)->getJson('/api/admin/simulation/bengaluru')->assertStatus(403);
        $this->asToken($vol3Token)->getJson('/api/organization/simulation/bengaluru')->assertStatus(403);
        $this->asToken($vol3Token)->getJson('/api/camp-admin/simulation/bengaluru')->assertStatus(403);

        // 6. Verify OSRM outage does not fabricate road distance or ETA
        Http::fake([
            'router.project-osrm.org/*' => function () {
                throw new ConnectionException('Simulated OSRM timeout');
            },
        ]);
        $failSnap = $this->asToken($adminToken)
            ->getJson('/api/admin/simulation/bengaluru')
            ->assertStatus(200);
        $failChecks = collect($failSnap->json('scenario_checks'))->keyBy('sos_code');
        $this->assertSame('route_unavailable', $failChecks['SOS-003']['route_status']);
        $this->assertNull($failChecks['SOS-003']['road_distance_km']);
        $this->assertNull($failChecks['SOS-003']['estimated_travel_time_minutes']);
    }
}
