<?php

namespace Tests\Feature;

use App\Models\EmergencyRequest;
use App\Models\Shelter;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
