<?php

namespace App\Services;

use App\Models\EmergencyRequest;
use App\Models\EmergencyRequestStatusHistory;
use App\Models\OfflineSyncRecord;
use App\Models\Shelter;
use App\Support\GeoDistance;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class EmergencyAlertService
{
    /**
     * Allowed emergency status transitions keyed by current normalized status.
     */
    public const ALLOWED_TRANSITIONS = [
        'submitted' => ['pending', 'assigned', 'accepted', 'in_progress', 'rejected', 'cancelled'],
        'pending' => ['assigned', 'accepted', 'in_progress', 'rejected', 'cancelled'],
        'assigned' => ['accepted', 'in_progress', 'rejected', 'cancelled', 'pending'],
        'accepted' => ['in_progress', 'resolved', 'rejected', 'cancelled'],
        'in_progress' => ['resolved', 'cancelled'],
        'resolved' => [],
        'rejected' => [],
        'cancelled' => [],
    ];

    /**
     * Idempotently ingest a public live SOS or offline-synchronized SOS alert.
     *
     * @return array{alert: EmergencyRequest, duplicate: bool}
     */
    public function ingestSosAlert(
        array $payload,
        string $source = 'android_sos',
        ?int $submittedByUserId = null,
        ?CarbonInterface $syncedAt = null
    ): array {
        $clientMessageId = trim((string) $payload['client_message_id']);
        $now = now();
        $capturedAt = isset($payload['captured_at']) && $payload['captured_at'] !== null
            ? Carbon::parse($payload['captured_at'])
            : $now;
        $hopCount = max(0, (int) ($payload['hop_count'] ?? 0));

        $existing = EmergencyRequest::where('client_message_id', $clientMessageId)->first();
        if ($existing) {
            if ($source === 'offline_sync') {
                $this->recordOfflineSyncAudit(
                    $clientMessageId,
                    $existing->id,
                    $submittedByUserId,
                    $hopCount,
                    $capturedAt,
                    $existing->received_at ?? $existing->created_at ?? $now,
                    $syncedAt ?? $now,
                    'duplicate',
                    $payload
                );
            }

            return ['alert' => $existing, 'duplicate' => true];
        }

        try {
            $alert = DB::transaction(function () use (
                $clientMessageId,
                $payload,
                $source,
                $submittedByUserId,
                $capturedAt,
                $syncedAt,
                $hopCount,
                $now
            ) {
                $tempNumber = 'TMP-' . str_replace('.', '', uniqid('', true));
                $receivedAt = $now;
                $effectiveSyncedAt = $source === 'offline_sync' ? ($syncedAt ?? $now) : null;

                $alert = EmergencyRequest::create([
                    'request_number' => $tempNumber,
                    'client_message_id' => $clientMessageId,
                    'disaster_event_id' => null,
                    'request_type' => 'SOS',
                    'description' => isset($payload['message']) ? trim((string) $payload['message']) : null,
                    'location_name' => null,
                    'latitude' => $payload['latitude'] ?? null,
                    'longitude' => $payload['longitude'] ?? null,
                    'people_affected' => 1,
                    'priority' => 'critical',
                    'status' => 'submitted',
                    'source' => $source,
                    'hop_count' => $hopCount,
                    'captured_at' => $capturedAt,
                    'received_at' => $receivedAt,
                    'synced_at' => $effectiveSyncedAt,
                    'requester_name' => null,
                    'requester_phone' => null,
                ]);

                $trackingCode = sprintf('DMS-SOS-%s-%05d', $now->format('Y'), $alert->id);
                $alert->update(['request_number' => $trackingCode]);

                EmergencyRequestStatusHistory::create([
                    'emergency_request_id' => $alert->id,
                    'from_status' => null,
                    'to_status' => 'submitted',
                    'changed_by' => $submittedByUserId,
                    'note' => $source === 'offline_sync'
                        ? "Offline SOS synchronized (hops: {$hopCount})."
                        : 'Public SOS alert submitted.',
                    'changed_at' => $receivedAt,
                ]);

                if ($source === 'offline_sync') {
                    $this->recordOfflineSyncAudit(
                        $clientMessageId,
                        $alert->id,
                        $submittedByUserId,
                        $hopCount,
                        $capturedAt,
                        $receivedAt,
                        $effectiveSyncedAt ?? $now,
                        'synced',
                        $payload
                    );
                }

                return $alert->fresh();
            });

            return ['alert' => $alert, 'duplicate' => false];
        } catch (QueryException $e) {
            // Concurrent duplicate submission hit unique index on client_message_id.
            $existingAfterRace = EmergencyRequest::where('client_message_id', $clientMessageId)->first();
            if ($existingAfterRace) {
                return ['alert' => $existingAfterRace, 'duplicate' => true];
            }

            throw $e;
        }
    }

    /**
     * Transition an emergency alert/request to a validated target status and log history.
     *
     * @throws \InvalidArgumentException When the transition is invalid.
     */
    public function transitionStatus(
        EmergencyRequest $alert,
        string $toStatus,
        ?int $changedByUserId = null,
        ?string $note = null
    ): EmergencyRequest {
        $fromStatus = strtolower((string) $alert->status);
        $target = strtolower($toStatus);

        if ($fromStatus === $target) {
            return $alert;
        }

        $allowed = self::ALLOWED_TRANSITIONS[$fromStatus] ?? [];
        if (!in_array($target, $allowed, true)) {
            throw new \InvalidArgumentException("Invalid status transition from '{$fromStatus}' to '{$target}'.");
        }

        return DB::transaction(function () use ($alert, $fromStatus, $target, $changedByUserId, $note) {
            $alert->update(['status' => $target]);

            EmergencyRequestStatusHistory::create([
                'emergency_request_id' => $alert->id,
                'from_status' => $fromStatus,
                'to_status' => $target,
                'changed_by' => $changedByUserId,
                'note' => $note,
                'changed_at' => now(),
            ]);

            return $alert->fresh(['statusHistories', 'assignedVolunteer']);
        });
    }

    /**
     * Find up to 5 nearby open shelters sorted by Haversine distance when coordinates exist.
     */
    public function findNearbyShelters(?float $latitude, ?float $longitude, float $radiusKm = 50.0, int $limit = 5): array
    {
        if ($latitude === null || $longitude === null) {
            return [];
        }

        return Shelter::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->where('status', '!=', 'CLOSED')
            ->get()
            ->map(function ($shelter) use ($latitude, $longitude) {
                $distanceKm = GeoDistance::haversineKm(
                    $latitude,
                    $longitude,
                    (float) $shelter->latitude,
                    (float) $shelter->longitude
                );

                return [
                    'shelter_id' => $shelter->shelter_id,
                    'shelter_name' => $shelter->shelter_name,
                    'camp_type' => $shelter->camp_type ?? 'shelter',
                    'area' => $shelter->area,
                    'address' => $shelter->address,
                    'latitude' => $shelter->latitude,
                    'longitude' => $shelter->longitude,
                    'distance_km' => $distanceKm,
                    'available_capacity' => max(0, (int) $shelter->capacity - (int) $shelter->current_occupancy),
                    'status' => $shelter->status,
                    'has_food' => (bool) ($shelter->has_food ?? true),
                    'has_water' => (bool) ($shelter->has_water ?? true),
                    'has_medical' => (bool) ($shelter->has_medical ?? false),
                ];
            })
            ->filter(fn (array $item) => $item['distance_km'] <= $radiusKm)
            ->sortBy('distance_km')
            ->take($limit)
            ->values()
            ->all();
    }

    private function recordOfflineSyncAudit(
        string $clientMessageId,
        ?int $emergencyRequestId,
        ?int $submittedByUserId,
        int $hopCount,
        CarbonInterface $capturedAt,
        CarbonInterface $receivedAt,
        CarbonInterface $syncedAt,
        string $syncStatus,
        array $payload
    ): void {
        $existingRecord = OfflineSyncRecord::where('client_message_id', $clientMessageId)->first();
        if ($existingRecord) {
            $existingRecord->update([
                'synced_at' => $syncedAt,
                'sync_status' => $syncStatus,
                'hop_count' => max((int) $existingRecord->hop_count, $hopCount),
            ]);

            return;
        }

        OfflineSyncRecord::create([
            'client_message_id' => $clientMessageId,
            'emergency_request_id' => $emergencyRequestId,
            'submitted_by_user_id' => $submittedByUserId,
            'hop_count' => $hopCount,
            'captured_at' => $capturedAt,
            'received_at' => $receivedAt,
            'synced_at' => $syncedAt,
            'sync_status' => $syncStatus,
            'payload_snapshot' => [
                'alert_type' => 'SOS',
                'has_coordinates' => isset($payload['latitude'], $payload['longitude']),
                'hop_count' => $hopCount,
            ],
        ]);
    }
}
