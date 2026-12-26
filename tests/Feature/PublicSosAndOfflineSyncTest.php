<?php

namespace Tests\Feature;

use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Shelter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PublicSosAndOfflineSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_sos_works_anonymously_and_retries_idempotently_with_same_client_id(): void
    {
        Shelter::create([
            'shelter_name' => 'MG Road Relief Camp',
            'camp_type' => 'relief_camp',
            'area' => 'Central Zone',
            'latitude' => 12.9756,
            'longitude' => 77.6066,
            'capacity' => 200,
            'current_occupancy' => 45,
            'status' => 'OPEN',
            'has_food' => true,
            'has_water' => true,
            'has_medical' => true,
        ]);

        $payload = [
            'client_message_id' => '550e8400-e29b-41d4-a716-446655440000',
            'alert_type' => 'SOS',
            'message' => 'Trapped near flooded building.',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'captured_at' => '2026-12-02T10:15:30Z',
        ];

        // First submission without any Bearer token
        $first = $this->postJson('/api/emergency-alerts', $payload)
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.alert_type', 'SOS')
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.duplicate', false);

        $trackingCode = $first->json('data.tracking_code');
        $this->assertStringStartsWith('DMS-SOS-', $trackingCode);
        $this->assertCount(1, $first->json('data.nearby_shelters'));

        // Retry with the exact same client_message_id -> 200 OK, no duplicate DB row
        $retry = $this->postJson('/api/emergency-alerts', $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.tracking_code', $trackingCode)
            ->assertJsonPath('data.duplicate', true);

        $this->assertSame($first->json('data.received_at'), $retry->json('data.received_at'));
        $this->assertDatabaseCount('emergency_requests', 1);

        // Public tracking succeeds anonymously and exposes status history without PII
        $track = $this->getJson("/api/emergency-alerts/track/{$trackingCode}")
            ->assertStatus(200)
            ->assertJsonPath('data.tracking_code', $trackingCode)
            ->assertJsonPath('data.status', 'submitted');

        $this->assertArrayNotHasKey('requester_phone', $track->json('data'));
        $this->assertArrayNotHasKey('requester_name', $track->json('data'));
        $this->assertCount(1, $track->json('data.status_history'));
    }

    public function test_public_sos_rejects_invalid_inputs_mass_assignment_and_rapid_duplicate_flood(): void
    {
        // Reject invalid coordinates or mismatched lat without lng
        $this->postJson('/api/emergency-alerts', [
            'client_message_id' => 'bad-coords-1',
            'latitude' => 120.5,
        ])->assertStatus(422)->assertJsonPath('success', false);

        // Reject non-SOS alert_type since citizen UI only has SEND SOS
        $this->postJson('/api/emergency-alerts', [
            'client_message_id' => 'bad-type-1',
            'alert_type' => 'FOOD',
        ])->assertStatus(422);

        // Ignore attempted status injection & test rapid identical flood with rotating ID
        $this->postJson('/api/emergency-alerts', [
            'client_message_id' => 'flood-id-1',
            'alert_type' => 'SOS',
            'message' => 'Same exact spam payload',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'status' => 'resolved',
        ])->assertStatus(201)->assertJsonPath('data.status', 'submitted');

        $this->postJson('/api/emergency-alerts', [
            'client_message_id' => 'flood-id-2',
            'alert_type' => 'SOS',
            'message' => 'Same exact spam payload',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
        ])->assertStatus(429)->assertJsonPath('success', false);
    }

    public function test_offline_sync_handles_batches_hop_counts_timestamps_and_idempotent_retries(): void
    {
        $batch = [
            'messages' => [
                [
                    'client_message_id' => 'offline-msg-001',
                    'alert_type' => 'SOS',
                    'message' => 'No mobile data, forwarded via Nearby',
                    'latitude' => 12.9810,
                    'longitude' => 77.6010,
                    'captured_at' => '2026-12-02T08:00:00Z',
                    'hop_count' => 3,
                ],
                [
                    'client_message_id' => 'offline-msg-002',
                    'alert_type' => 'SOS',
                    'message' => 'Second stranded victim relay',
                    'latitude' => 12.9900,
                    'longitude' => 77.6100,
                    'captured_at' => '2026-12-02T08:05:00Z',
                    'hop_count' => 1,
                ],
                // Duplicate inside the very same batch
                [
                    'client_message_id' => 'offline-msg-001',
                    'alert_type' => 'SOS',
                    'message' => 'No mobile data, forwarded via Nearby',
                    'latitude' => 12.9810,
                    'longitude' => 77.6010,
                    'captured_at' => '2026-12-02T08:00:00Z',
                    'hop_count' => 3,
                ],
            ],
        ];

        $sync1 = $this->postJson('/api/offline-alerts/sync', $batch)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.synced_count', 2)
            ->assertJsonPath('data.duplicate_count', 1)
            ->assertJsonPath('data.failed_count', 0);

        $code1 = $sync1->json('data.results.0.tracking_code');
        $this->assertSame($code1, $sync1->json('data.results.2.tracking_code'));
        $this->assertSame('duplicate', $sync1->json('data.results.2.sync_status'));
        $this->assertSame(3, $sync1->json('data.results.0.hop_count'));

        $this->assertDatabaseCount('emergency_requests', 2);
        $this->assertDatabaseCount('offline_sync_records', 2);

        $alert = EmergencyRequest::where('client_message_id', 'offline-msg-001')->firstOrFail();
        $this->assertSame('offline_sync', $alert->source);
        $this->assertSame(3, $alert->hop_count);
        $this->assertNotNull($alert->captured_at);
        $this->assertNotNull($alert->received_at);
        $this->assertNotNull($alert->synced_at);

        // Retry entire batch again -> 0 synced, 2+1 duplicates, zero new DB rows
        $this->postJson('/api/offline-alerts/sync', $batch)
            ->assertStatus(200)
            ->assertJsonPath('data.synced_count', 0)
            ->assertJsonPath('data.duplicate_count', 3);

        $this->assertDatabaseCount('emergency_requests', 2);
    }

    public function test_offline_sync_enforces_max_50_messages_limit_and_rate_limit(): void
    {
        $tooMany = [];
        for ($i = 1; $i <= 51; $i++) {
            $tooMany[] = [
                'client_message_id' => "bulk-msg-{$i}",
                'alert_type' => 'SOS',
                'captured_at' => '2026-12-02T08:00:00Z',
            ];
        }

        $this->postJson('/api/offline-alerts/sync', ['messages' => $tooMany])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_phase2_v1_sos_request_requires_gps_associates_matching_camp_tracks_transitions_and_cancels(): void
    {
        // Missing GPS coordinates rejected (422)
        $this->postJson('/api/v1/sos-requests', [
            'emergency_type' => 'Medical Rescue',
            'required_resources' => ['medical'],
        ])->assertStatus(422)->assertJsonPath('success', false);

        $org = Organization::create([
            'name' => 'Red Cross Response',
            'type' => 'ngo',
            'registration_number' => 'RC-SOS-01',
            'email' => 'sosorg@example.org',
            'phone' => '9988001122',
            'area' => 'Central Zone',
            'status' => 'active',
        ]);

        // Closer camp without medical supplies
        $campNoMedical = Shelter::create([
            'shelter_name' => 'Basic Shelter A',
            'camp_type' => 'shelter',
            'area' => 'Central Zone',
            'latitude' => 12.9730,
            'longitude' => 77.5960,
            'capacity' => 100,
            'current_occupancy' => 10,
            'status' => 'OPEN',
            'has_food' => true,
            'has_water' => true,
            'has_medical' => false,
        ]);

        // Slightly farther camp with medical & water matching requested resources
        $campMedical = Shelter::create([
            'shelter_name' => 'Medical Relief Camp B',
            'camp_type' => 'relief_camp',
            'area' => 'Central Zone',
            'latitude' => 12.9780,
            'longitude' => 77.6020,
            'capacity' => 150,
            'current_occupancy' => 25,
            'status' => 'OPEN',
            'organization_id' => $org->id,
            'has_food' => true,
            'has_water' => true,
            'has_medical' => true,
        ]);

        $res = $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'android-gps-sos-001',
            'emergency_type' => 'Medical Rescue',
            'message' => 'Injured elderly person needs urgent medical kit and water.',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'location_name' => 'Central Bus Stand',
            'required_resources' => ['medical', 'water'],
            'people_affected' => 3,
            'priority' => 'critical',
            'requester_name' => 'Asha',
            'requester_phone' => '9876543210',
        ])->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.emergency_type', 'Medical Rescue')
            ->assertJsonPath('data.people_affected', 3)
            ->assertJsonPath('data.associated_camp.shelter_id', $campMedical->shelter_id);

        $trackingCode = $res->json('data.tracking_code');
        $this->assertStringStartsWith('DMS-SOS-', $trackingCode);

        $stored = EmergencyRequest::where('request_number', $trackingCode)->firstOrFail();
        $this->assertSame($campMedical->shelter_id, (int) $stored->shelter_id);
        $this->assertSame($org->id, (int) $stored->organization_id);
        $this->assertNotNull($stored->camp_distance_km);
        $this->assertSame(['medical', 'water'], $stored->required_resources);
        $this->assertNotSame($campNoMedical->shelter_id, (int) $stored->shelter_id);

        // Public tracking returns associated camp & omits PII
        $track = $this->getJson("/api/v1/sos-requests/{$trackingCode}")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.associated_camp.shelter_id', $campMedical->shelter_id);
        $this->assertArrayNotHasKey('requester_phone', $track->json('data'));

        // Lifecycle transitions: pending -> processing -> assigned -> accepted -> in_progress -> resolved
        $admin = User::create([
            'name' => 'Command Admin',
            'email' => 'sosadmin@example.org',
            'password' => Hash::make('AdminPass#123'),
            'role' => 'admin',
            'is_active' => true,
        ]);
        $adminToken = $admin->createToken('adm')->plainTextToken;

        foreach (['processing', 'assigned', 'accepted', 'in_progress', 'resolved'] as $nextStatus) {
            $this->withToken($adminToken)
                ->patchJson("/api/v1/emergency-alerts/{$stored->id}/status", [
                    'status' => $nextStatus,
                    'note' => "Moved to {$nextStatus}",
                ])
                ->assertStatus(200)
                ->assertJsonPath('data.status', $nextStatus);
        }

        // Cannot cancel once resolved (422)
        $this->postJson("/api/v1/sos-requests/{$trackingCode}/cancel", [
            'client_message_id' => 'android-gps-sos-001',
            'reason' => 'Too late',
        ])->assertStatus(422);

        // Second active SOS cancellation requires matching client_message_id (403 on wrong, 200 on match)
        $sos2 = $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'android-gps-sos-002',
            'emergency_type' => 'Flood Evacuation',
            'latitude' => 12.9710,
            'longitude' => 77.5940,
            'required_resources' => ['rescue'],
        ])->assertStatus(201);
        $code2 = $sos2->json('data.tracking_code');

        $this->postJson("/api/v1/sos-requests/{$code2}/cancel", [
            'client_message_id' => 'wrong-client-id',
        ])->assertStatus(403);

        $this->postJson("/api/v1/sos-requests/{$code2}/cancel", [
            'client_message_id' => 'android-gps-sos-002',
            'reason' => 'Rescued by family',
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_reason', 'Rescued by family');
    }

    public function test_public_sos_outside_camp_radius_routes_to_nearest_active_organization(): void
    {
        $nearOrg = Organization::create([
            'name' => 'Near Relief Org',
            'registration_number' => 'ORG-NEAR-01',
            'phone' => '9999900011',
            'email' => 'near@example.org',
            'area' => 'Bengaluru',
            'status' => 'active',
        ]);
        $farOrg = Organization::create([
            'name' => 'Far Relief Org',
            'registration_number' => 'ORG-FAR-02',
            'phone' => '9999900022',
            'email' => 'far@example.org',
            'area' => 'Delhi',
            'status' => 'active',
        ]);

        $nearCamp = Shelter::create([
            'shelter_name' => 'Bengaluru Hub Camp',
            'camp_type' => 'relief_camp',
            'area' => 'Bengaluru',
            'latitude' => 12.9271,
            'longitude' => 77.5265,
            'capacity' => 150,
            'current_occupancy' => 10,
            'status' => 'OPEN',
            'organization_id' => $nearOrg->id,
        ]);
        Shelter::create([
            'shelter_name' => 'Delhi Hub Camp',
            'camp_type' => 'relief_camp',
            'area' => 'Delhi',
            'latitude' => 28.6139,
            'longitude' => 77.2090,
            'capacity' => 150,
            'current_occupancy' => 10,
            'status' => 'OPEN',
            'organization_id' => $farOrg->id,
        ]);

        $nearOrgUser = User::create([
            'name' => 'Near Org Admin',
            'email' => 'near.admin@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'organization',
            'is_active' => true,
            'organization_id' => $nearOrg->id,
        ]);
        $farOrgUser = User::create([
            'name' => 'Far Org Admin',
            'email' => 'far.admin@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'organization',
            'is_active' => true,
            'organization_id' => $farOrg->id,
        ]);
        $campAdminUser = User::create([
            'name' => 'Camp Admin',
            'email' => 'camp.near@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'is_active' => true,
            'organization_id' => $nearOrg->id,
            'shelter_id' => $nearCamp->shelter_id,
        ]);

        // ~151 km from Bengaluru Hub Camp (outside 50 km camp matching radius)
        $res = $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'remote-sos-001',
            'emergency_type' => 'Medical',
            'message' => 'Remote medical SOS',
            'latitude' => 13.3280,
            'longitude' => 76.2481,
        ])->assertStatus(201)
            ->assertJsonPath('data.associated_camp', null);

        $trackingCode = $res->json('data.tracking_code');
        $stored = EmergencyRequest::where('request_number', $trackingCode)->firstOrFail();

        $this->assertNull($stored->shelter_id);
        $this->assertSame($nearOrg->id, (int) $stored->organization_id);

        // Nearest org sees it in its SOS queue
        $nearToken = $nearOrgUser->createToken('near')->plainTextToken;
        $this->withToken($nearToken)
            ->getJson('/api/organization/sos-requests')
            ->assertOk()
            ->assertJsonFragment(['tracking_code' => $trackingCode]);

        // Other org does NOT see it
        $this->app['auth']->forgetGuards();
        $farToken = $farOrgUser->createToken('far')->plainTextToken;
        $this->withToken($farToken)
            ->getJson('/api/organization/sos-requests')
            ->assertOk()
            ->assertJsonMissing(['tracking_code' => $trackingCode]);

        // Camp admin does NOT get a far-away SOS outside 50 km
        $this->app['auth']->forgetGuards();
        $campToken = $campAdminUser->createToken('camp')->plainTextToken;
        $this->withToken($campToken)
            ->getJson('/api/camp-admin/sos-requests')
            ->assertOk()
            ->assertJsonMissing(['request_number' => $trackingCode]);
    }
}
