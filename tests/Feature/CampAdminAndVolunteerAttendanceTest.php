<?php

namespace Tests\Feature;

use App\Models\CampInventory;
use App\Models\CampInventoryMovement;
use App\Models\CampQrSession;
use App\Models\DisasterEvent;
use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerAttendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CampAdminAndVolunteerAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private function seedCampScenario(): array
    {
        $org = Organization::create([
            'name' => 'Red Cross Relief',
            'type' => 'ngo',
            'registration_number' => 'RC-CAMP-01',
            'email' => 'orgcamp@example.org',
            'phone' => '9000010000',
            'area' => 'North District',
            'status' => 'active',
        ]);

        $campA = Shelter::create([
            'shelter_name' => 'North District Hall',
            'camp_type' => 'relief_camp',
            'area' => 'North District',
            'latitude' => 13.1143,
            'longitude' => 80.2400,
            'capacity' => 300,
            'current_occupancy' => 150,
            'status' => 'OPEN',
            'organization_id' => $org->id,
            'has_food' => true,
            'has_water' => true,
            'has_medical' => true,
        ]);

        $campB = Shelter::create([
            'shelter_name' => 'Far Away South Camp',
            'camp_type' => 'relief_camp',
            'area' => 'Far South',
            'latitude' => 8.5241,
            'longitude' => 76.9366,
            'capacity' => 200,
            'current_occupancy' => 50,
            'status' => 'OPEN',
        ]);

        $campHead = User::create([
            'name' => 'Camp Head A',
            'email' => 'campheadA@example.org',
            'password' => Hash::make('CampPass#123'),
            'role' => 'camp_head',
            'organization_id' => $org->id,
            'shelter_id' => $campA->shelter_id,
            'is_active' => true,
        ]);

        $campHeadB = User::create([
            'name' => 'Camp Head B',
            'email' => 'campheadB@example.org',
            'password' => Hash::make('CampPass#123'),
            'role' => 'camp_head',
            'shelter_id' => $campB->shelter_id,
            'is_active' => true,
        ]);

        $admin = User::create([
            'name' => 'Main Admin',
            'email' => 'mainadmin@example.org',
            'password' => Hash::make('AdminPass#123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        // Legacy style linking (users.volunteer_id without volunteers.user_id)
        $volA = Volunteer::create([
            'volunteer_code' => 'VOL-2026-0001',
            'name' => 'Dr. Sarah Jenkins',
            'phone' => '9888877777',
            'skills' => 'Medical Triage',
            'organization_id' => $org->id,
            'shelter_id' => $campA->shelter_id,
            'is_available' => true,
            'assignment_status' => 'assigned',
            'current_latitude' => 13.1180,
            'current_longitude' => 80.2450,
            'location_shared_at' => now(),
        ]);

        $volAUser = User::create([
            'name' => 'Dr. Sarah Jenkins',
            'email' => 'sarah@example.org',
            'password' => Hash::make('VolPass#123'),
            'role' => 'volunteer',
            'organization_id' => $org->id,
            'shelter_id' => $campA->shelter_id,
            'volunteer_id' => $volA->volunteer_id,
            'is_active' => true,
        ]);

        $volOther = Volunteer::create([
            'volunteer_code' => 'VOL-2026-0099',
            'name' => 'Unrelated South Vol',
            'phone' => '9777766666',
            'skills' => 'Logistics',
            'shelter_id' => $campB->shelter_id,
            'is_available' => true,
            'assignment_status' => 'assigned',
        ]);

        $volOtherUser = User::create([
            'name' => 'Unrelated South Vol',
            'email' => 'southvol@example.org',
            'password' => Hash::make('VolPass#123'),
            'role' => 'volunteer',
            'shelter_id' => $campB->shelter_id,
            'volunteer_id' => $volOther->volunteer_id,
            'is_active' => true,
        ]);

        return compact('org', 'campA', 'campB', 'campHead', 'campHeadB', 'admin', 'volA', 'volAUser', 'volOther', 'volOtherUser');
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_camp_admin_rbac_and_strict_camp_isolation(): void
    {
        $s = $this->seedCampScenario();

        // Unauthenticated blocked (401)
        $this->getJson('/api/camp-admin/overview')->assertStatus(401);

        // Main Admin and Volunteer cannot call Camp Admin endpoints (403)
        $this->asToken($s['admin']->createToken('a')->plainTextToken)->getJson('/api/camp-admin/overview')->assertStatus(403);
        $this->asToken($s['volAUser']->createToken('v')->plainTextToken)->getJson('/api/camp-admin/overview')->assertStatus(403);

        // Camp Head without assigned shelter_id blocked (403)
        $unassignedHead = User::create([
            'name' => 'Unassigned Head',
            'email' => 'no-camp@example.org',
            'password' => Hash::make('Pass#1234'),
            'role' => 'camp_head',
            'is_active' => true,
        ]);
        $this->asToken($unassignedHead->createToken('u')->plainTextToken)->getJson('/api/camp-admin/overview')->assertStatus(403);

        // Camp Head A cannot access Main Admin or assign task to Camp B's volunteer (403)
        $headAToken = $s['campHead']->createToken('ca')->plainTextToken;
        $this->asToken($headAToken)->getJson('/api/admin/overview')->assertStatus(403);
        $this->asToken($headAToken)->postJson("/api/camp-admin/volunteers/{$s['volOther']->volunteer_id}/tasks", [
            'title' => 'Unauthorized cross-camp task',
        ])->assertStatus(403);

        // Camp Head A sees only Camp A overview & volunteers
        $this->asToken($headAToken)
            ->getJson('/api/camp-admin/overview')
            ->assertStatus(200)
            ->assertJsonPath('camp.shelter_name', 'North District Hall')
            ->assertJsonPath('metrics.available_capacity', 150)
            ->assertJsonPath('metrics.assigned_volunteers_count', 1);
    }

    public function test_camp_occupancy_resources_supply_requests_sos_and_map_coordination(): void
    {
        $s = $this->seedCampScenario();
        $headAToken = $s['campHead']->createToken('ca')->plainTextToken;

        // Camp info update
        $this->asToken($headAToken)
            ->putJson('/api/camp-admin/camp', [
                'contact_person' => 'Ramesh Head',
                'contact_phone' => '9900011223',
                'has_medical' => true,
            ])->assertStatus(200)->assertJsonPath('camp.contact_person', 'Ramesh Head');

        // Occupancy cannot exceed capacity (422)
        $this->asToken($headAToken)->putJson('/api/camp-admin/occupancy', ['current_occupancy' => 350])->assertStatus(422);
        $this->asToken($headAToken)->putJson('/api/camp-admin/occupancy', ['current_occupancy' => 300])
            ->assertStatus(200)->assertJsonPath('camp.status', 'FULL');

        // Request additional capacity
        $this->asToken($headAToken)->postJson('/api/camp-admin/occupancy/request-capacity', [
            'requested_capacity' => 100,
            'reason' => 'Overflow evacuees arriving from North District.',
        ])->assertStatus(201);

        // Camp inventory & supply requests
        $resource = Resource::create([
            'item_name' => 'Drinking Water Packs',
            'category' => 'water',
            'quantity_available' => 500,
            'unit' => 'packs',
            'warehouse_location' => 'Central Depot',
            'organization_id' => $s['org']->id,
        ]);
        CampInventory::create([
            'shelter_id' => $s['campA']->shelter_id,
            'resource_id' => $resource->resource_id,
            'quantity' => 30, // low stock <= 50
        ]);
        CampInventoryMovement::create([
            'shelter_id' => $s['campA']->shelter_id,
            'resource_id' => $resource->resource_id,
            'user_id' => $s['campHead']->id,
            'movement_type' => 'received',
            'quantity' => 30,
        ]);

        $this->asToken($headAToken)->getJson('/api/camp-admin/resources')
            ->assertStatus(200)
            ->assertJsonPath('inventories.0.is_low_stock', true)
            ->assertJsonCount(1, 'movements');

        $this->asToken($headAToken)->postJson('/api/camp-admin/supply-requests', [
            'resource_id' => $resource->resource_id,
            'requested_quantity' => 200,
            'urgency' => 'critical',
            'reason' => 'Water stock critically low.',
        ])->assertStatus(201)->assertJsonPath('supply_request.status', 'PENDING_REVIEW');

        // SOS Monitoring & Map Privacy: nearby SOS visible, far-away SOS hidden
        $event = DisasterEvent::create([
            'title' => 'North Flood',
            'slug' => 'north-flood-2026',
            'type' => 'flood',
            'severity' => 'critical',
            'status' => 'active',
            'location_name' => 'North District',
        ]);

        $nearSos = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-00501',
            'disaster_event_id' => $event->id,
            'request_type' => 'SOS',
            'description' => 'Need shelter near North District',
            'location_name' => 'North District Main Road',
            'latitude' => 13.1200,
            'longitude' => 80.2420,
            'priority' => 'critical',
            'status' => 'pending',
        ]);

        $farSos = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-00502',
            'disaster_event_id' => $event->id,
            'request_type' => 'SOS',
            'description' => 'Unrelated far south emergency',
            'location_name' => 'Far South Beach',
            'latitude' => 8.5000,
            'longitude' => 76.9000,
            'priority' => 'high',
            'status' => 'pending',
        ]);

        $this->asToken($headAToken)->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200)
            ->assertJsonCount(1, 'sos_requests')
            ->assertJsonPath('sos_requests.0.request_number', 'DMS-SOS-2026-00501');

        // Map shows Camp A, nearSos, and consented volA (without farSos or unrelated volunteer)
        $this->asToken($headAToken)->getJson('/api/camp-admin/map')
            ->assertStatus(200)
            ->assertJsonPath('assigned_camp.shelter_name', 'North District Hall')
            ->assertJsonCount(1, 'sos_requests')
            ->assertJsonCount(1, 'volunteers');

        // Recommend assigned camp for nearSos works, farSos rejected (403)
        $this->asToken($headAToken)->postJson('/api/camp-admin/recommendations', [
            'emergency_request_id' => $nearSos->id,
            'recommendation_note' => 'Only 0.6 km away, food and medical available.',
        ])->assertStatus(201);

        $this->asToken($headAToken)->postJson('/api/camp-admin/recommendations', [
            'emergency_request_id' => $farSos->id,
            'recommendation_note' => 'Out of scope attempt.',
        ])->assertStatus(403);
    }

    public function test_volunteer_qr_pin_security_check_in_duty_duration_and_dashboard_sync(): void
    {
        $s = $this->seedCampScenario();
        $volToken = $s['volAUser']->createToken('vol')->plainTextToken;
        $headAToken = $s['campHead']->createToken('ca')->plainTextToken;
        $headBToken = $s['campHeadB']->createToken('cb')->plainTextToken;

        // Volunteer retrieves opaque QR token & regenerates PIN (pin_hash never exposed)
        $qrRes = $this->asToken($volToken)->getJson('/api/volunteer/qr-pin')
            ->assertStatus(200);
        $qrToken = $qrRes->json('data.qr_token');
        $this->assertStringStartsWith('VQR-', $qrToken);
        $this->assertArrayNotHasKey('pin_hash', $qrRes->json('data'));

        $pinRes = $this->asToken($volToken)->postJson('/api/volunteer/pin/regenerate')->assertStatus(200);
        $pin = $pinRes->json('data.pin');
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $pin);

        // Unauthorized Camp Head B cannot verify Vol A
        $this->asToken($headBToken)->postJson('/api/camp-admin/verify', [
            'method' => 'qr',
            'qr_token' => $qrToken,
        ])->assertStatus(403);

        // Expired PIN is rejected (422)
        $s['volA']->update(['pin_expires_at' => now()->subMinute()]);
        $this->asToken($headAToken)->postJson('/api/camp-admin/verify', [
            'method' => 'pin',
            'volunteer_identifier' => 'VOL-2026-0001',
            'pin' => $pin,
        ])->assertStatus(422);

        // Regenerate valid PIN, verify PIN succeeds and consumes PIN (cannot reuse!)
        $pin2 = $this->asToken($volToken)->postJson('/api/volunteer/pin/regenerate')->json('data.pin');

        $this->asToken($headAToken)->postJson('/api/camp-admin/verify', [
            'method' => 'pin',
            'volunteer_identifier' => 'VOL-2026-0001',
            'pin' => $pin2,
        ])->assertStatus(200)->assertJsonPath('volunteer.name', 'Dr. Sarah Jenkins');

        // Reusing same PIN immediately fails (422)
        $this->asToken($headAToken)->postJson('/api/camp-admin/verify', [
            'method' => 'pin',
            'volunteer_identifier' => 'VOL-2026-0001',
            'pin' => $pin2,
        ])->assertStatus(422);

        // Attempt limit lockout (5 wrong attempts -> 429)
        $pin3 = $this->asToken($volToken)->postJson('/api/volunteer/pin/regenerate')->json('data.pin');
        $wrongPin = $pin3 === '111111' ? '222222' : '111111';
        for ($i = 1; $i <= 4; $i++) {
            $this->asToken($headAToken)->postJson('/api/camp-admin/verify', [
                'method' => 'pin',
                'volunteer_identifier' => 'VOL-2026-0001',
                'pin' => $wrongPin,
            ])->assertStatus(422);
        }
        $this->asToken($headAToken)->postJson('/api/camp-admin/verify', [
            'method' => 'pin',
            'volunteer_identifier' => 'VOL-2026-0001',
            'pin' => $wrongPin,
        ])->assertStatus(429);

        // Reset lock and verify QR check-in + duplicate check-in prevention
        $s['volA']->update(['pin_attempts' => 0, 'pin_locked_until' => null]);
        $this->asToken($headAToken)->postJson('/api/camp-admin/verify', [
            'method' => 'qr',
            'qr_token' => $qrToken,
        ])->assertStatus(200);

        $checkIn = $this->asToken($headAToken)->postJson('/api/camp-admin/attendance/check-in', [
            'volunteer_id' => $s['volA']->volunteer_id,
            'verification_method' => 'qr',
        ])->assertStatus(201);
        $attId = $checkIn->json('attendance.id');

        // Duplicate active check-in rejected (409)
        $this->asToken($headAToken)->postJson('/api/camp-admin/attendance/check-in', [
            'volunteer_id' => $s['volA']->volunteer_id,
            'verification_method' => 'qr',
        ])->assertStatus(409);

        // Start duty separately & verify Volunteer Dashboard shows active incomplete shift (null duration)
        $this->asToken($headAToken)->postJson("/api/camp-admin/attendance/{$attId}/start-duty")
            ->assertStatus(200)
            ->assertJsonPath('attendance.status', 'on_duty');

        $this->asToken($volToken)->getJson('/api/volunteer/attendance')
            ->assertStatus(200)
            ->assertJsonPath('data.active_attendance.camp_name', 'North District Hall')
            ->assertJsonPath('data.active_attendance.duty_duration_minutes', null)
            ->assertJsonPath('data.active_attendance.status_label', 'On Duty');

        // Another volunteer cannot see Vol A's attendance
        $this->asToken($s['volOtherUser']->createToken('vo')->plainTextToken)
            ->getJson('/api/volunteer/attendance')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data.records');

        // Backdate duty_started_at by 90 minutes cleanly to test duration math on check-out
        VolunteerAttendance::where('id', $attId)->update(['duty_started_at' => now()->subMinutes(90)]);

        // Cross-camp Camp Head B cannot check out Camp A's attendance (404)
        $this->asToken($headBToken)->postJson("/api/camp-admin/attendance/{$attId}/check-out")->assertStatus(404);

        $this->asToken($headAToken)->postJson("/api/camp-admin/attendance/{$attId}/check-out")
            ->assertStatus(200)
            ->assertJsonPath('attendance.status', 'checked_out')
            ->assertJsonPath('attendance.duty_duration_minutes', 90)
            ->assertJsonPath('attendance.duty_duration_formatted', '1h 30m');

        // Volunteer Dashboard now displays completed shift + duration
        $this->asToken($volToken)->getJson('/api/volunteer/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.attendance_history.0.duty_duration_minutes', 90)
            ->assertJsonPath('data.attendance_history.0.status_label', 'Checked Out');
    }

    public function test_dynamic_60s_camp_qr_volunteer_checkin_security_and_multi_volunteer_flow(): void
    {
        $s = $this->seedCampScenario();

        // Create a second volunteer assigned to Camp A to test multi-volunteer shared 60s QR
        $volA2 = Volunteer::create([
            'volunteer_code' => 'VOL-2026-0002',
            'name' => 'Arjun Nair',
            'phone' => '9888877778',
            'skills' => 'First Aid',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'is_available' => true,
            'assignment_status' => 'assigned',
        ]);
        $volA2User = User::create([
            'name' => 'Arjun Nair',
            'email' => 'arjun@example.org',
            'password' => Hash::make('VolPass#123'),
            'role' => 'volunteer',
            'organization_id' => $s['org']->id,
            'shelter_id' => $s['campA']->shelter_id,
            'volunteer_id' => $volA2->volunteer_id,
            'is_active' => true,
        ]);

        $headAToken = $s['campHead']->createToken('ca')->plainTextToken;
        $volAToken = $s['volAUser']->createToken('va')->plainTextToken;
        $volA2Token = $volA2User->createToken('va2')->plainTextToken;
        $volOtherToken = $s['volOtherUser']->createToken('vo')->plainTextToken;

        // 1. Unauthenticated access rejected (401)
        $this->postJson('/api/volunteer/camp-qr/preview', ['qr_token' => 'CQR-invalid'])
            ->assertStatus(401);

        // 2. Camp Admin generates 60-second dynamic QR; DB stores SHA-256 hash only & hides token_hash
        $gen = $this->asToken($headAToken)->postJson('/api/camp-admin/qr/generate')
            ->assertStatus(201)
            ->assertJsonPath('ttl_seconds', 60)
            ->assertJsonPath('camp.shelter_name', 'North District Hall');

        $qrToken = $gen->json('qr_token');
        $this->assertStringStartsWith('CQR-', $qrToken);

        $session = CampQrSession::first();
        $this->assertNotNull($session);
        $this->assertNotSame($qrToken, $session->token_hash);
        $this->assertSame(hash('sha256', $qrToken), $session->token_hash);
        $this->assertArrayNotHasKey('token_hash', $session->toArray());

        // 3. Unauthorized volunteer from Camp B rejected (403)
        $this->asToken($volOtherToken)->postJson('/api/volunteer/camp-qr/preview', [
            'qr_token' => $qrToken,
        ])->assertStatus(403);

        // 4. First authorized volunteer previews and confirms check-in (201)
        $this->asToken($volAToken)->postJson('/api/volunteer/camp-qr/preview', [
            'qr_token' => $qrToken,
        ])->assertStatus(200)
            ->assertJsonPath('data.camp.shelter_name', 'North District Hall');

        $ci1 = $this->asToken($volAToken)->postJson('/api/volunteer/camp-qr/check-in', [
            'qr_token' => $qrToken,
        ])->assertStatus(201)
            ->assertJsonPath('data.attendance.verification_method', 'camp_qr')
            ->assertJsonPath('data.attendance.status', 'checked_in');
        $att1Id = $ci1->json('data.attendance.id');

        // 5. Same 60s QR still works for a second authorized volunteer at Camp A (multi-volunteer)
        $this->asToken($volA2Token)->postJson('/api/volunteer/camp-qr/check-in', [
            'qr_token' => $qrToken,
        ])->assertStatus(201)
            ->assertJsonPath('data.attendance.volunteer_id', $volA2->volunteer_id);

        // 6. Volunteer 1 checks out, then attempts to reuse the same QR session -> rejected (409)
        $this->asToken($headAToken)->postJson("/api/camp-admin/attendance/{$att1Id}/start-duty")->assertStatus(200);
        $this->asToken($headAToken)->postJson("/api/camp-admin/attendance/{$att1Id}/check-out")->assertStatus(200);

        $this->asToken($volAToken)->postJson('/api/volunteer/camp-qr/check-in', [
            'qr_token' => $qrToken,
        ])->assertStatus(409);

        // 7. Generating a new QR revokes previous session and blocks duplicate active check-in for volA2 (409)
        $gen2 = $this->asToken($headAToken)->postJson('/api/camp-admin/qr/generate')->assertStatus(201);
        $qrToken2 = $gen2->json('qr_token');

        $this->asToken($volA2Token)->postJson('/api/volunteer/camp-qr/check-in', [
            'qr_token' => $qrToken2,
        ])->assertStatus(409);

        // Revoked first token rejected (422)
        $this->asToken($volAToken)->postJson('/api/volunteer/camp-qr/preview', [
            'qr_token' => $qrToken,
        ])->assertStatus(422);

        // 8. Expired QR (>60s) rejected (422)
        CampQrSession::where('token_hash', hash('sha256', $qrToken2))
            ->update(['expires_at' => now()->subSecond()]);

        $this->asToken($volAToken)->postJson('/api/volunteer/camp-qr/preview', [
            'qr_token' => $qrToken2,
        ])->assertStatus(422);

        // 9. Volunteer Dashboard reflects camp_qr check-in -> duty -> check-out history
        $this->asToken($volAToken)->getJson('/api/volunteer/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.attendance_history.0.verification_method', 'camp_qr')
            ->assertJsonPath('data.attendance_history.0.status', 'checked_out');

        // 10. Rate limit enforcement on volunteer camp-qr endpoint (429 after 15 calls/min)
        for ($i = 0; $i < 16; $i++) {
            $resp = $this->asToken($volAToken)->postJson('/api/volunteer/camp-qr/preview', [
                'qr_token' => 'CQR-invalidtokenvalue1234567890',
            ]);
            if ($resp->status() === 429) {
                break;
            }
        }
        $this->assertSame(429, $resp->status());
    }

    public function test_volunteer_self_service_start_duty_and_check_out_with_camp_admin_live_counts(): void
    {
        $s = $this->seedCampScenario();
        $headAToken = $s['campHead']->createToken('ca')->plainTextToken;
        $volAToken = $s['volAUser']->createToken('va')->plainTextToken;

        // Volunteer cannot start duty or check out with no active check-in (404)
        $this->asToken($volAToken)->postJson('/api/volunteer/attendance/start-duty')->assertStatus(404);
        $this->asToken($volAToken)->postJson('/api/volunteer/attendance/check-out')->assertStatus(404);

        // Camp Admin generates 60s QR; volunteer scans and checks in without starting duty immediately
        $qrToken = $this->asToken($headAToken)->postJson('/api/camp-admin/qr/generate')->assertStatus(201)->json('qr_token');

        $this->asToken($volAToken)->postJson('/api/volunteer/camp-qr/check-in', [
            'qr_token' => $qrToken,
            'start_duty' => false,
        ])->assertStatus(201)
            ->assertJsonPath('data.attendance.status', 'checked_in');

        // Camp Admin sees checked_in_count = 1, on_duty_count = 0, and latest_verified_scan
        $this->asToken($headAToken)->getJson('/api/camp-admin/attendance')
            ->assertStatus(200)
            ->assertJsonPath('checked_in_count', 1)
            ->assertJsonPath('on_duty_count', 0)
            ->assertJsonPath('latest_verified_scan.volunteer_name', 'Dr. Sarah Jenkins')
            ->assertJsonPath('latest_verified_scan.verification_method', 'camp_qr');

        // Volunteer self-starts duty -> status becomes on_duty; calling start-duty again returns 422
        $this->asToken($volAToken)->postJson('/api/volunteer/attendance/start-duty')
            ->assertStatus(200)
            ->assertJsonPath('data.attendance.status', 'on_duty');

        $this->asToken($volAToken)->postJson('/api/volunteer/attendance/start-duty')->assertStatus(422);

        $this->asToken($headAToken)->getJson('/api/camp-admin/attendance')
            ->assertStatus(200)
            ->assertJsonPath('checked_in_count', 0)
            ->assertJsonPath('on_duty_count', 1);

        // Volunteer ends duty (check-out) -> status becomes checked_out and second check-out returns 404
        $this->asToken($volAToken)->postJson('/api/volunteer/attendance/check-out')
            ->assertStatus(200)
            ->assertJsonPath('data.attendance.status', 'checked_out');

        $this->asToken($volAToken)->postJson('/api/volunteer/attendance/check-out')->assertStatus(404);

        // Next QR scan with start_duty: true records check_in_at + duty_started_at immediately
        $qrToken2 = $this->asToken($headAToken)->postJson('/api/camp-admin/qr/generate')->assertStatus(201)->json('qr_token');
        $this->asToken($volAToken)->postJson('/api/volunteer/camp-qr/check-in', [
            'qr_token' => $qrToken2,
            'start_duty' => true,
        ])->assertStatus(201)
            ->assertJsonPath('data.attendance.status', 'on_duty');
    }
}
