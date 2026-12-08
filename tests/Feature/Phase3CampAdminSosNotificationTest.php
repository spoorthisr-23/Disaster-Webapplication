<?php

namespace Tests\Feature;

use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Shelter;
use App\Models\User;
use App\Services\CampAdminNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase3CampAdminSosNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function seedTwoCampsScenario(): array
    {
        $org = Organization::create([
            'name' => 'Red Cross Response',
            'type' => 'ngo',
            'registration_number' => 'RC-PH3-01',
            'email' => 'orgph3@example.org',
            'phone' => '9000020000',
            'area' => 'Chennai',
            'status' => 'active',
        ]);

        $campA = Shelter::create([
            'shelter_name' => 'North District Community Hall',
            'camp_type' => 'relief_camp',
            'area' => 'North District',
            'latitude' => 13.1143,
            'longitude' => 80.2400,
            'capacity' => 300,
            'current_occupancy' => 120,
            'status' => 'OPEN',
            'organization_id' => $org->id,
            'has_food' => true,
            'has_water' => true,
            'has_medical' => true,
        ]);

        $campB = Shelter::create([
            'shelter_name' => 'Highland Heights Recreation Center',
            'camp_type' => 'shelter',
            'area' => 'Highland Heights',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'capacity' => 400,
            'current_occupancy' => 65,
            'status' => 'OPEN',
            'has_food' => true,
            'has_water' => true,
            'has_medical' => false,
        ]);

        $campAdminA = User::create([
            'name' => 'Camp Head A',
            'email' => 'campa@example.org',
            'password' => Hash::make('CampPass#123'),
            'role' => 'camp_head',
            'organization_id' => $org->id,
            'shelter_id' => $campA->shelter_id,
            'is_active' => true,
        ]);

        $campAdminB = User::create([
            'name' => 'Camp Admin B',
            'email' => 'campb@example.org',
            'password' => Hash::make('CampPass#123'),
            'role' => 'camp_admin',
            'shelter_id' => $campB->shelter_id,
            'is_active' => true,
        ]);

        $mainAdmin = User::create([
            'name' => 'Main Admin',
            'email' => 'main@example.org',
            'password' => Hash::make('AdminPass#123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $volunteerUser = User::create([
            'name' => 'Volunteer User',
            'email' => 'vol@example.org',
            'password' => Hash::make('VolPass#123'),
            'role' => 'volunteer',
            'shelter_id' => $campA->shelter_id,
            'is_active' => true,
        ]);

        return compact('org', 'campA', 'campB', 'campAdminA', 'campAdminB', 'mainAdmin', 'volunteerUser');
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_new_sos_notifies_only_assigned_camp_admin_prevents_duplicates_and_supports_polling_and_map(): void
    {
        $s = $this->seedTwoCampsScenario();
        $tokenA = $s['campAdminA']->createToken('ca')->plainTextToken;
        $tokenB = $s['campAdminB']->createToken('cb')->plainTextToken;

        // 1. Affected person 1 submits anonymous SOS near Camp A (Chennai)
        $sos1 = $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'phase3-sos-001',
            'emergency_type' => 'Medical Rescue',
            'message' => 'Two injured elders trapped near flooded street.',
            'latitude' => 13.1155,
            'longitude' => 80.2412,
            'location_name' => 'North District Sector 2',
            'priority' => 'critical',
            'people_affected' => 2,
            'required_resources' => ['medical', 'water'],
        ])->assertStatus(201);

        $code1 = $sos1->json('data.tracking_code');
        $alert1 = EmergencyRequest::where('request_number', $code1)->firstOrFail();
        $this->assertSame($s['campA']->shelter_id, (int) $alert1->shelter_id);

        // 2. Camp Admin A receives exactly 1 unread notification; Camp Admin B receives 0
        $notifA = $this->asToken($tokenA)->getJson('/api/camp-admin/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 1)
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('notifications.0.tracking_code', $code1)
            ->assertJsonPath('notifications.0.emergency_type', 'Medical Rescue')
            ->assertJsonPath('notifications.0.required_resources.0', 'medical');

        $notifId = $notifA->json('notifications.0.id');

        $this->asToken($tokenB)->getJson('/api/camp-admin/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 0)
            ->assertJsonCount(0, 'notifications');

        // 3. Duplicate prevention: idempotent SOS retry + explicit service call create zero extra notifications
        $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'phase3-sos-001',
            'latitude' => 13.1155,
            'longitude' => 80.2412,
        ])->assertStatus(200);

        app(CampAdminNotificationService::class)->notifyCampAdminsForNewSos($alert1);

        $this->assertSame(1, $s['campAdminA']->notifications()->count());

        // 4. Camp Admin A sees complete SOS details & GPS on SOS Monitoring and Map
        $this->asToken($tokenA)->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200)
            ->assertJsonPath('unread_notifications_count', 1)
            ->assertJsonCount(1, 'sos_requests')
            ->assertJsonPath('sos_requests.0.tracking_code', $code1)
            ->assertJsonPath('sos_requests.0.emergency_type', 'Medical Rescue')
            ->assertJsonPath('sos_requests.0.description', 'Two injured elders trapped near flooded street.')
            ->assertJsonPath('sos_requests.0.priority', 'critical')
            ->assertJsonPath('sos_requests.0.people_affected', 2)
            ->assertJsonPath('sos_requests.0.location_name', 'North District Sector 2')
            ->assertJsonPath('sos_requests.0.required_resources', ['medical', 'water'])
            ->assertJsonPath('sos_requests.0.associated_camp.shelter_id', $s['campA']->shelter_id)
            ->assertJsonPath('sos_requests.0.status', 'pending');

        // 5. Camp Admin B cannot see Camp A's SOS or mark Camp A's notification read
        $this->asToken($tokenB)->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200)
            ->assertJsonCount(0, 'sos_requests');

        $this->asToken($tokenB)->postJson("/api/camp-admin/notifications/{$notifId}/read")
            ->assertStatus(404);

        // 6. Second affected person submits SOS near Camp A -> appears immediately on next poll & map
        $sos2 = $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'phase3-sos-002',
            'emergency_type' => 'Food & Water',
            'message' => 'Family stranded on rooftop.',
            'latitude' => 13.1210,
            'longitude' => 80.2490,
            'location_name' => 'North Bridge',
            'priority' => 'high',
            'people_affected' => 4,
            'required_resources' => ['food', 'water'],
        ])->assertStatus(201);
        $code2 = $sos2->json('data.tracking_code');

        $this->asToken($tokenA)->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200)
            ->assertJsonPath('unread_notifications_count', 2)
            ->assertJsonCount(2, 'sos_requests')
            ->assertJsonPath('sos_requests.0.tracking_code', $code2)
            ->assertJsonPath('sos_requests.1.tracking_code', $code1);

        $this->asToken($tokenA)->getJson('/api/camp-admin/map')
            ->assertStatus(200)
            ->assertJsonCount(2, 'sos_requests');

        // 7. Mark single notification read and mark-all read updates unread count cleanly
        $this->asToken($tokenA)->postJson("/api/camp-admin/notifications/{$notifId}/read")
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 1);

        $this->asToken($tokenA)->getJson('/api/camp-admin/notifications?unread_only=1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'notifications');

        $this->asToken($tokenA)->postJson('/api/camp-admin/notifications/read-all')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 0);
    }

    public function test_camp_admin_can_update_authorized_sos_status_and_blocks_cross_camp_or_invalid_access(): void
    {
        $s = $this->seedTwoCampsScenario();
        $tokenA = $s['campAdminA']->createToken('ca')->plainTextToken;
        $tokenB = $s['campAdminB']->createToken('cb')->plainTextToken;
        $mainToken = $s['mainAdmin']->createToken('adm')->plainTextToken;
        $volToken = $s['volunteerUser']->createToken('vol')->plainTextToken;

        $sosRes = $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'phase3-status-001',
            'emergency_type' => 'Flood Evacuation',
            'message' => 'Water rising near ground floor.',
            'latitude' => 13.1145,
            'longitude' => 80.2405,
            'location_name' => 'North Street',
            'priority' => 'high',
            'people_affected' => 3,
            'required_resources' => ['rescue'],
        ])->assertStatus(201);

        $trackingCode = $sosRes->json('data.tracking_code');
        $alert = EmergencyRequest::where('request_number', $trackingCode)->firstOrFail();

        // Unauthorized callers rejected (401 unauthenticated, 403 non-camp-admin)
        $this->getJson('/api/camp-admin/sos-requests')->assertStatus(401);
        $this->getJson('/api/camp-admin/notifications')->assertStatus(401);
        $this->patchJson("/api/camp-admin/sos-requests/{$alert->id}/status", ['status' => 'processing'])->assertStatus(401);

        $this->asToken($mainToken)->getJson('/api/camp-admin/sos-requests')->assertStatus(403);
        $this->asToken($volToken)->patchJson("/api/camp-admin/sos-requests/{$alert->id}/status", ['status' => 'processing'])->assertStatus(403);

        // Camp Admin B cannot update Camp A's SOS request (403)
        $this->asToken($tokenB)->patchJson("/api/camp-admin/sos-requests/{$alert->id}/status", [
            'status' => 'processing',
        ])->assertStatus(403);

        // Camp Admin A transitions status through authorized workflow
        foreach (['processing', 'assigned', 'accepted', 'in_progress', 'resolved'] as $nextStatus) {
            $this->asToken($tokenA)->patchJson("/api/camp-admin/sos-requests/{$alert->id}/status", [
                'status' => $nextStatus,
                'note' => "Transitioned to {$nextStatus}",
            ])->assertStatus(200)
                ->assertJsonPath('sos_request.status', $nextStatus);
        }

        // Invalid transition from terminal resolved -> pending rejected (422)
        $this->asToken($tokenA)->patchJson("/api/camp-admin/sos-requests/{$alert->id}/status", [
            'status' => 'pending',
        ])->assertStatus(422);

        // Affected person's tracking endpoint reflects Camp Admin's updated status
        $this->getJson("/api/v1/sos-requests/{$trackingCode}")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'resolved');

        // Cancelling a pending SOS records cancelled_at & hides it unless ?status=cancelled
        $sosCancel = $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'phase3-cancel-001',
            'latitude' => 13.1143,
            'longitude' => 80.2400,
        ])->assertStatus(201);
        $cancelAlert = EmergencyRequest::where('request_number', $sosCancel->json('data.tracking_code'))->firstOrFail();

        $this->asToken($tokenA)->patchJson("/api/camp-admin/sos-requests/{$cancelAlert->id}/status", [
            'status' => 'cancelled',
            'note' => 'Duplicate call resolved on site.',
        ])->assertStatus(200)
            ->assertJsonPath('sos_request.status', 'cancelled');

        $this->asToken($tokenA)->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200)
            ->assertJsonMissing(['tracking_code' => $cancelAlert->request_number]);

        $this->asToken($tokenA)->getJson('/api/camp-admin/sos-requests?status=cancelled')
            ->assertStatus(200)
            ->assertJsonPath('sos_requests.0.tracking_code', $cancelAlert->request_number);
    }

    public function test_reassigning_camp_admin_to_another_camp_isolates_notifications_and_auth_shelter(): void
    {
        $s = $this->seedTwoCampsScenario();
        $adminToken = $s['mainAdmin']->createToken('main')->plainTextToken;
        $tokenA = $s['campAdminA']->createToken('ca')->plainTextToken;

        // 1. SOS submitted near Camp A triggers unread notification for Camp Admin A
        $sosA = $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'phase3-reassign-camp-a',
            'latitude' => 13.1145,
            'longitude' => 80.2405,
            'location_name' => 'North District Street',
            'priority' => 'critical',
        ])->assertStatus(201);

        $notifRes = $this->asToken($tokenA)->getJson('/api/camp-admin/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('camp.shelter_id', $s['campA']->shelter_id);
        $campANotifId = $notifRes->json('notifications.0.id');

        // 2. Main Admin reassigns Camp Admin A from Camp A to Camp B
        $this->asToken($adminToken)
            ->patchJson("/api/admin/users/{$s['campAdminA']->id}/role", [
                'role' => 'camp_head',
                'shelter_id' => $s['campB']->shelter_id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('user.shelter_id', $s['campB']->shelter_id);

        // 3. /api/me reflects new assigned shelter
        $this->asToken($tokenA)->getJson('/api/me')
            ->assertStatus(200)
            ->assertJsonPath('user.shelter_id', $s['campB']->shelter_id)
            ->assertJsonPath('user.shelter.shelter_name', $s['campB']->shelter_name);

        // 4. Camp A SOS and Camp A notifications must NOT leak into Camp B context
        $this->asToken($tokenA)->getJson('/api/camp-admin/overview')
            ->assertStatus(200)
            ->assertJsonPath('camp.shelter_id', $s['campB']->shelter_id)
            ->assertJsonPath('metrics.unread_notifications_count', 0);

        $this->asToken($tokenA)->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200)
            ->assertJsonPath('camp.shelter_id', $s['campB']->shelter_id)
            ->assertJsonPath('unread_notifications_count', 0)
            ->assertJsonCount(0, 'sos_requests');

        $this->asToken($tokenA)->getJson('/api/camp-admin/notifications')
            ->assertStatus(200)
            ->assertJsonPath('camp.shelter_id', $s['campB']->shelter_id)
            ->assertJsonPath('unread_count', 0)
            ->assertJsonCount(0, 'notifications');

        $this->asToken($tokenA)->postJson("/api/camp-admin/notifications/{$campANotifId}/read")
            ->assertStatus(403);

        // 5. SOS submitted near Camp B notifies the reassigned admin under Camp B scope only
        $sosB = $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'phase3-reassign-camp-b',
            'latitude' => 12.9718,
            'longitude' => 77.5948,
            'location_name' => 'Highland Heights Sector',
            'priority' => 'high',
        ])->assertStatus(201);

        $codeB = $sosB->json('data.tracking_code');
        $this->assertSame($s['campB']->shelter_id, (int) $sosB->json('data.associated_camp.shelter_id'));

        $this->asToken($tokenA)->getJson('/api/camp-admin/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.tracking_code', $codeB)
            ->assertJsonPath('notifications.0.shelter_id', $s['campB']->shelter_id);

        $this->asToken($tokenA)->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200)
            ->assertJsonCount(1, 'sos_requests')
            ->assertJsonPath('sos_requests.0.tracking_code', $codeB)
            ->assertJsonPath('sos_requests.0.associated_camp.shelter_id', $s['campB']->shelter_id);

        // Unused variable guard
        $this->assertNotEmpty($sosA->json('data.tracking_code'));
    }
}
