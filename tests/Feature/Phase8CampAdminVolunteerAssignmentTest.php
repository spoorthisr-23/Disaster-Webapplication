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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase8CampAdminVolunteerAssignmentTest extends TestCase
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

    private function seedScenario(): array
    {
        $org = Organization::create([
            'name' => 'Phase 8 Relief Ops',
            'type' => 'ngo',
            'registration_number' => 'PH8-ORG-' . uniqid(),
            'email' => 'orgph8@example.org',
            'phone' => '9000080000',
            'area' => 'Bengaluru',
            'status' => 'active',
        ]);

        $otherOrg = Organization::create([
            'name' => 'Other Camp Org',
            'type' => 'ngo',
            'registration_number' => 'PH8-OTHER-' . uniqid(),
            'email' => 'otherph8@example.org',
            'phone' => '9000080001',
            'area' => 'Chennai',
            'status' => 'active',
        ]);

        $campA = Shelter::create([
            'shelter_name' => 'Highland Heights Recreation Center',
            'camp_type' => 'relief_camp',
            'area' => 'Highland Heights',
            'latitude' => 12.9850,
            'longitude' => 77.6100,
            'capacity' => 300,
            'current_occupancy' => 45,
            'status' => 'OPEN',
            'organization_id' => $org->id,
        ]);

        $campB = Shelter::create([
            'shelter_name' => 'North District Community Hall',
            'camp_type' => 'relief_camp',
            'area' => 'North District',
            'latitude' => 13.0827,
            'longitude' => 80.2707,
            'capacity' => 250,
            'current_occupancy' => 30,
            'status' => 'OPEN',
            'organization_id' => $otherOrg->id,
        ]);

        $campAdminA = User::create([
            'name' => 'Camp Admin Highland',
            'email' => 'campa.ph8@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $org->id,
            'shelter_id' => $campA->shelter_id,
            'is_active' => true,
        ]);

        $campAdminB = User::create([
            'name' => 'Camp Admin North',
            'email' => 'campb.ph8@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $otherOrg->id,
            'shelter_id' => $campB->shelter_id,
            'is_active' => true,
        ]);

        $orgUser = User::create([
            'name' => 'Org Coordinator',
            'email' => 'orguser.ph8@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'organization',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);

        $water = Resource::create([
            'item_name' => 'Drinking Water Pack (10L)',
            'category' => 'Water & Hydration',
            'quantity_available' => 400,
            'unit' => 'packs',
            'organization_id' => $org->id,
            'warehouse_location' => 'Depot A',
            'last_updated' => now(),
        ]);

        CampInventory::create([
            'shelter_id' => $campA->shelter_id,
            'resource_id' => $water->resource_id,
            'quantity' => 50,
        ]);

        $sos = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-80001',
            'request_type' => 'SOS',
            'emergency_type' => 'Water & Medical',
            'description' => 'Urgent aid required',
            'required_resources' => ['water'],
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'location_name' => 'Indiranagar Sector 2',
            'shelter_id' => $campA->shelter_id,
            'organization_id' => $org->id,
            'people_affected' => 4,
            'priority' => 'critical',
            'status' => 'pending',
        ]);

        $secondSos = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-80002',
            'request_type' => 'SOS',
            'emergency_type' => 'Rescue',
            'description' => 'Secondary SOS',
            'required_resources' => [],
            'latitude' => 12.9730,
            'longitude' => 77.5960,
            'location_name' => 'Domlur Flyover',
            'shelter_id' => $campA->shelter_id,
            'organization_id' => $org->id,
            'people_affected' => 2,
            'priority' => 'high',
            'status' => 'pending',
        ]);

        return compact('org', 'otherOrg', 'campA', 'campB', 'campAdminA', 'campAdminB', 'orgUser', 'sos', 'secondSos');
    }

    private function createVolunteer(array $attrs): array
    {
        $vol = Volunteer::create([
            'name' => $attrs['name'],
            'phone' => '+9199000' . random_int(10000, 99999),
            'skills' => $attrs['skills'] ?? 'Water Distribution, First Aid',
            'experience_years' => $attrs['experience_years'] ?? 4,
            'assigned_area' => 'Highland Heights',
            'organization_id' => $attrs['organization_id'],
            'shelter_id' => $attrs['shelter_id'],
            'is_available' => $attrs['is_available'] ?? true,
            'assignment_status' => $attrs['assignment_status'] ?? 'available',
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
            'is_active' => $attrs['is_active'] ?? true,
        ]);

        $vol->forceFill(['user_id' => $user->id])->save();

        return ['volunteer' => $vol->fresh(), 'user' => $user];
    }

    public function test_camp_admin_views_details_and_manually_assigns_non_recommended_volunteer_with_notification_and_history(): void
    {
        $s = $this->seedScenario();

        // Rank #1 (recommended): faster total delivery (6m road + 9m collection = 15m)
        $volRank1 = $this->createVolunteer([
            'name' => 'Recommended Fastest',
            'email' => 'rank1@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9850,
            'lng' => 77.6100,
            'shared_at' => now()->subMinutes(5),
        ]);

        // Rank #2: slightly slower total delivery (4m road + 15m collection = 19m), manually chosen by Camp Admin!
        $volRank2 = $this->createVolunteer([
            'name' => 'Manual Choice Nurse',
            'email' => 'rank2@example.org',
            'skills' => 'Trauma Nurse, Water Distribution',
            'experience_years' => 8,
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'lat' => 12.9720,
            'lng' => 77.5950,
            'shared_at' => now()->subMinutes(5),
        ]);

        Http::fake([
            'router.project-osrm.org/route/v1/driving/77.610000,12.985000;77.594600,12.971600*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 2800, 'duration' => 360]],
            ], 200),
            'router.project-osrm.org/route/v1/driving/77.595000,12.972000;77.594600,12.971600*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 1400, 'duration' => 240]],
            ], 200),
            'router.project-osrm.org/route/v1/driving/77.595000,12.972000;77.610000,12.985000*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 3100, 'duration' => 360]],
            ], 200),
        ]);

        $campAToken = $s['campAdminA']->createToken('ca')->plainTextToken;

        // 1. Ranked volunteer list shows road, collection, and total delivery times
        $listRes = $this->asToken($campAToken)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos']->id}/nearby-volunteers")
            ->assertStatus(200)
            ->assertJsonPath('recommended_volunteer.volunteer_id', $volRank1['volunteer']->volunteer_id);

        $this->assertSame($volRank1['volunteer']->volunteer_id, $listRes->json('volunteers.0.volunteer_id'));
        $this->assertEquals(15.0, $listRes->json('volunteers.0.total_estimated_delivery_time_minutes'));
        $this->assertSame($volRank2['volunteer']->volunteer_id, $listRes->json('volunteers.1.volunteer_id'));
        $this->assertEquals(4.0, $listRes->json('volunteers.1.road_travel_time_minutes'));
        $this->assertEquals(15.0, $listRes->json('volunteers.1.resource_collection_time_minutes'));
        $this->assertEquals(19.0, $listRes->json('volunteers.1.total_estimated_delivery_time_minutes'));

        // 2. Camp Admin inspects full details for Volunteer Rank #2 before deciding
        $this->asToken($campAToken)
            ->getJson("/api/camp-admin/volunteers/{$volRank2['volunteer']->volunteer_id}")
            ->assertStatus(200)
            ->assertJsonPath('volunteer.name', 'Manual Choice Nurse')
            ->assertJsonPath('volunteer.experience_years', 8)
            ->assertJsonPath('volunteer.registered_camp.shelter_id', $s['campA']->shelter_id);

        // 3. Camp Admin makes the final decision and manually assigns Rank #2 volunteer with custom notes
        $assignRes = $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [
                'volunteer_id' => $volRank2['volunteer']->volunteer_id,
                'notes' => 'Selected manually due to trauma nurse certification.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('sos_request.status', 'assigned')
            ->assertJsonPath('sos_request.assigned_volunteer.volunteer_id', $volRank2['volunteer']->volunteer_id)
            ->assertJsonPath('assignment.volunteer_id', $volRank2['volunteer']->volunteer_id)
            ->assertJsonPath('assignment.notes', 'Selected manually due to trauma nurse certification.')
            ->assertJsonCount(1, 'sos_request.assignment_history');

        $assignmentId = $assignRes->json('assignment.id');

        // 4. Only the selected volunteer receives notification; Rank #1 receives none
        $rank2Token = $volRank2['user']->createToken('r2')->plainTextToken;
        $rank1Token = $volRank1['user']->createToken('r1')->plainTextToken;

        $this->asToken($rank2Token)
            ->getJson('/api/volunteer/notifications?unread_only=1')
            ->assertStatus(200)
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonPath('data.notifications.0.assignment_id', $assignmentId)
            ->assertJsonPath('data.notifications.0.tracking_code', $s['sos']->request_number);

        $this->asToken($rank1Token)
            ->getJson('/api/volunteer/notifications?unread_only=1')
            ->assertStatus(200)
            ->assertJsonPath('data.unread_count', 0);

        // 5. Camp Admin assignment history & SOS monitoring reflect assignment history
        $this->asToken($campAToken)
            ->getJson('/api/camp-admin/assignments')
            ->assertStatus(200)
            ->assertJsonPath('total_count', 1)
            ->assertJsonPath('active_assignments.0.id', $assignmentId)
            ->assertJsonPath('assignment_history.0.tracking_code', $s['sos']->request_number);

        $this->asToken($campAToken)
            ->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200)
            ->assertJsonPath('sos_requests.1.assigned_volunteer.volunteer_id', $volRank2['volunteer']->volunteer_id)
            ->assertJsonCount(1, 'sos_requests.1.assignment_history');

        // 6. Selected volunteer rejects -> freed cleanly -> Camp Admin reassigns Rank #1; BOTH remain in assignment_history!
        $this->asToken($rank2Token)
            ->patchJson("/api/assignments/{$assignmentId}/reject", [
                'rejection_reason' => 'Road blocked by fallen tree.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'rejected');

        $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [
                'volunteer_id' => $volRank1['volunteer']->volunteer_id,
                'notes' => 'Reassigned after initial volunteer declined.',
            ])
            ->assertStatus(201)
            ->assertJsonCount(2, 'sos_request.assignment_history')
            ->assertJsonPath('sos_request.assignment_history.0.volunteer_id', $volRank1['volunteer']->volunteer_id)
            ->assertJsonPath('sos_request.assignment_history.1.status', 'rejected');
    }

    public function test_prevents_conflicting_assignments_terminal_sos_and_unauthorized_access(): void
    {
        $s = $this->seedScenario();

        $volActive = $this->createVolunteer([
            'name' => 'Active Responder',
            'email' => 'active.ph8@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
        ]);

        $volSecond = $this->createVolunteer([
            'name' => 'Backup Responder',
            'email' => 'backup.ph8@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
        ]);

        $volDeactivated = $this->createVolunteer([
            'name' => 'Disabled Responder',
            'email' => 'disabled.ph8@example.org',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'is_active' => false,
        ]);

        $volCampB = $this->createVolunteer([
            'name' => 'Camp B Volunteer',
            'email' => 'campbvol.ph8@example.org',
            'organization_id' => $s['otherOrg']->id,
            'shelter_id' => $s['campB']->shelter_id,
        ]);

        $campAToken = $s['campAdminA']->createToken('ca')->plainTextToken;
        $campBToken = $s['campAdminB']->createToken('cb')->plainTextToken;
        $orgToken = $s['orgUser']->createToken('org')->plainTextToken;
        $volToken = $volActive['user']->createToken('vol')->plainTextToken;

        // Auth & role guards
        $this->getJson('/api/camp-admin/assignments')->assertStatus(401);
        $this->asToken($volToken)->getJson('/api/camp-admin/assignments')->assertStatus(403);
        $this->asToken($orgToken)->getJson("/api/camp-admin/volunteers/{$volActive['volunteer']->volunteer_id}")->assertStatus(403);

        // Cross-camp authorization guards (Camp Admin A vs Camp B, Camp Admin B vs Camp A)
        $this->asToken($campBToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [
                'volunteer_id' => $volActive['volunteer']->volunteer_id,
            ])
            ->assertStatus(403);

        $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [
                'volunteer_id' => $volCampB['volunteer']->volunteer_id,
            ])
            ->assertStatus(403);

        $this->asToken($campAToken)
            ->getJson("/api/camp-admin/volunteers/{$volCampB['volunteer']->volunteer_id}")
            ->assertStatus(403);

        // Validation guards
        $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [])
            ->assertStatus(422);

        $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [
                'volunteer_id' => $volDeactivated['volunteer']->volunteer_id,
            ])
            ->assertStatus(422);

        // First assignment succeeds
        $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [
                'volunteer_id' => $volActive['volunteer']->volunteer_id,
            ])
            ->assertStatus(201);

        // Conflicting assignment #1: same SOS assigned again -> 409 Conflict
        $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [
                'volunteer_id' => $volSecond['volunteer']->volunteer_id,
            ])
            ->assertStatus(409);

        // Conflicting assignment #2: already-busy volunteer assigned to second SOS -> 409 Conflict
        $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['secondSos']->id}/assign-volunteer", [
                'volunteer_id' => $volActive['volunteer']->volunteer_id,
            ])
            ->assertStatus(409);

        // Terminal SOS status (cancelled) rejected -> 422
        $s['secondSos']->update(['status' => 'cancelled']);
        $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['secondSos']->id}/assign-volunteer", [
                'volunteer_id' => $volSecond['volunteer']->volunteer_id,
            ])
            ->assertStatus(422);
    }
}
