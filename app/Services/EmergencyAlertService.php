<?php

namespace App\Services;

use App\Models\EmergencyRequest;
use App\Models\EmergencyRequestStatusHistory;
use App\Models\OfflineSyncRecord;
use App\Models\Organization;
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
        'submitted' => ['pending', 'processing', 'assigned', 'accepted', 'in_progress', 'rejected', 'cancelled'],
        'pending' => ['processing', 'assigned', 'accepted', 'in_progress', 'rejected', 'cancelled'],
        'processing' => ['assigned', 'accepted', 'in_progress', 'rejected', 'cancelled'],
        'assigned' => ['processing', 'accepted', 'in_progress', 'rejected', 'cancelled', 'pending'],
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
        ?CarbonInterface $syncedAt = null,
        string $initialStatus = 'submitted'
    ): array {
        $clientMessageId = trim((string) $payload['client_message_id']);
        $now = now();
        $capturedAt = isset($payload['captured_at']) && $payload['captured_at'] !== null
            ? Carbon::parse($payload['captured_at'])
            : $now;
        $hopCount = max(0, (int) ($payload['hop_count'] ?? 0));
        $normalizedStatus = strtolower(trim($initialStatus)) ?: 'submitted';

        $existing = EmergencyRequest::with('shelter')->where('client_message_id', $clientMessageId)->first();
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

        $latitude = isset($payload['latitude']) ? (float) $payload['latitude'] : null;
        $longitude = isset($payload['longitude']) ? (float) $payload['longitude'] : null;
        $requiredResources = $this->normalizeResources($payload['required_resources'] ?? null);
        $explicitShelterId = isset($payload['shelter_id']) ? (int) $payload['shelter_id'] : null;
        $bestCamp = $this->resolveBestCamp($latitude, $longitude, $requiredResources ?? [], $explicitShelterId);
        $fallbackOrg = $bestCamp === null ? $this->resolveFallbackOrganization($latitude, $longitude) : null;

        try {
            $alert = DB::transaction(function () use (
                $clientMessageId,
                $payload,
                $source,
                $submittedByUserId,
                $capturedAt,
                $syncedAt,
                $hopCount,
                $now,
                $normalizedStatus,
                $latitude,
                $longitude,
                $requiredResources,
                $bestCamp,
                $fallbackOrg
            ) {
                $tempNumber = 'TMP-' . str_replace('.', '', uniqid('', true));
                $receivedAt = $now;
                $effectiveSyncedAt = $source === 'offline_sync' ? ($syncedAt ?? $now) : null;
                $priority = strtolower((string) ($payload['priority'] ?? $payload['severity'] ?? 'critical'));
                if (! in_array($priority, ['low', 'medium', 'high', 'critical'], true)) {
                    $priority = 'critical';
                }

                $alert = EmergencyRequest::create([
                    'request_number' => $tempNumber,
                    'client_message_id' => $clientMessageId,
                    'disaster_event_id' => $payload['disaster_event_id'] ?? null,
                    'request_type' => 'SOS',
                    'emergency_type' => isset($payload['emergency_type']) ? trim((string) $payload['emergency_type']) : null,
                    'description' => isset($payload['message']) ? trim((string) $payload['message']) : null,
                    'required_resources' => $requiredResources,
                    'location_name' => isset($payload['location_name']) ? trim((string) $payload['location_name']) : null,
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'shelter_id' => $bestCamp['shelter']->shelter_id ?? null,
                    'camp_distance_km' => $bestCamp['distance_km'] ?? null,
                    'organization_id' => $bestCamp['shelter']->organization_id ?? $fallbackOrg?->id,
                    'people_affected' => max(1, (int) ($payload['people_affected'] ?? 1)),
                    'priority' => $priority,
                    'status' => $normalizedStatus,
                    'source' => $source,
                    'hop_count' => $hopCount,
                    'captured_at' => $capturedAt,
                    'received_at' => $receivedAt,
                    'synced_at' => $effectiveSyncedAt,
                    'requester_name' => isset($payload['requester_name']) ? trim((string) $payload['requester_name']) : null,
                    'requester_phone' => isset($payload['requester_phone']) ? trim((string) $payload['requester_phone']) : null,
                ]);

                $trackingCode = sprintf('DMS-SOS-%s-%05d', $now->format('Y'), $alert->id);
                $alert->update(['request_number' => $trackingCode]);

                $campNote = isset($bestCamp['shelter'])
                    ? " Associated with camp {$bestCamp['shelter']->shelter_name}."
                    : ($fallbackOrg ? " Routed to organization {$fallbackOrg->name} (no camp within 50 km)." : '');

                EmergencyRequestStatusHistory::create([
                    'emergency_request_id' => $alert->id,
                    'from_status' => null,
                    'to_status' => $normalizedStatus,
                    'changed_by' => $submittedByUserId,
                    'note' => ($source === 'offline_sync'
                        ? "Offline SOS synchronized (hops: {$hopCount})."
                        : 'Public SOS alert submitted.') . $campNote,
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

                return $alert->fresh(['shelter']);
            });

            app(CampAdminNotificationService::class)->notifyCampAdminsForNewSos($alert);

            return ['alert' => $alert, 'duplicate' => false];
        } catch (QueryException $e) {
            // Concurrent duplicate submission hit unique index on client_message_id.
            $existingAfterRace = EmergencyRequest::with('shelter')->where('client_message_id', $clientMessageId)->first();
            if ($existingAfterRace) {
                return ['alert' => $existingAfterRace, 'duplicate' => true];
            }

            throw $e;
        }
    }

    /**
     * Cancel an active SOS alert and record audit history + timestamp.
     *
     * @throws \InvalidArgumentException When the alert cannot be cancelled from its current status.
     */
    public function cancelAlert(
        EmergencyRequest $alert,
        ?int $changedByUserId = null,
        ?string $reason = null
    ): EmergencyRequest {
        $normalizedReason = $reason !== null && trim($reason) !== '' ? trim($reason) : 'Cancelled by requester.';

        $updated = $this->transitionStatus($alert, 'cancelled', $changedByUserId, $normalizedReason);
        $updated->update([
            'cancelled_at' => now(),
            'cancellation_reason' => $normalizedReason,
        ]);

        return $updated->fresh(['statusHistories', 'assignedVolunteer', 'shelter']);
    }

    /**
     * Resolve the best non-closed camp matching GPS proximity, open capacity, and requested resources.
     *
     * @return array{shelter: Shelter, distance_km: ?float}|null
     */
    public function resolveBestCamp(
        ?float $latitude,
        ?float $longitude,
        array $requiredResources = [],
        ?int $explicitShelterId = null,
        float $radiusKm = 50.0
    ): ?array {
        if ($explicitShelterId !== null) {
            $explicit = Shelter::where('shelter_id', $explicitShelterId)
                ->where('status', '!=', 'CLOSED')
                ->first();
            if ($explicit) {
                $distanceKm = ($latitude !== null && $longitude !== null && $explicit->latitude !== null && $explicit->longitude !== null)
                    ? GeoDistance::haversineKm($latitude, $longitude, (float) $explicit->latitude, (float) $explicit->longitude)
                    : null;

                return ['shelter' => $explicit, 'distance_km' => $distanceKm];
            }
        }

        if ($latitude === null || $longitude === null) {
            return null;
        }

        $candidates = Shelter::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->where('status', '!=', 'CLOSED')
            ->get()
            ->map(function ($shelter) use ($latitude, $longitude, $requiredResources) {
                $distanceKm = GeoDistance::haversineKm(
                    $latitude,
                    $longitude,
                    (float) $shelter->latitude,
                    (float) $shelter->longitude
                );
                $available = max(0, (int) $shelter->capacity - (int) $shelter->current_occupancy);
                $resourceMatches = 0;

                foreach ($requiredResources as $resource) {
                    if (in_array($resource, ['medical', 'medicine'], true) && ($shelter->has_medical ?? false)) {
                        $resourceMatches++;
                    } elseif ($resource === 'food' && ($shelter->has_food ?? true)) {
                        $resourceMatches++;
                    } elseif ($resource === 'water' && ($shelter->has_water ?? true)) {
                        $resourceMatches++;
                    }
                }

                return [
                    'shelter' => $shelter,
                    'distance_km' => $distanceKm,
                    'has_capacity' => $available > 0 ? 1 : 0,
                    'resource_matches' => $resourceMatches,
                ];
            })
            ->filter(fn (array $item) => $item['distance_km'] <= $radiusKm)
            ->sort(function (array $a, array $b) {
                return [$b['has_capacity'], $b['resource_matches'], $a['distance_km']]
                    <=> [$a['has_capacity'], $a['resource_matches'], $b['distance_km']];
            })
            ->values();

        $best = $candidates->first();
        if (! $best) {
            return null;
        }

        return [
            'shelter' => $best['shelter'],
            'distance_km' => $best['distance_km'],
        ];
    }

    /**
     * When no relief camp falls within the camp-matching radius, route the SOS
     * to the nearest active organization (without assigning a far-away shelter).
     */
    public function resolveFallbackOrganization(?float $latitude, ?float $longitude): ?Organization
    {
        if ($latitude !== null && $longitude !== null) {
            /** @var \Illuminate\Database\Eloquent\Collection<int, Shelter> $shelters */
            $shelters = Shelter::with('organization')
                ->whereNotNull('organization_id')
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->where('status', '!=', 'CLOSED')
                ->get();

            $nearest = $shelters
                ->filter(fn ($s) => $s->organization !== null && strtolower((string) ($s->organization->status ?? 'active')) === 'active')
                ->map(fn ($s) => [
                    'organization' => $s->organization,
                    'distance_km' => GeoDistance::haversineKm($latitude, $longitude, (float) $s->latitude, (float) $s->longitude),
                ])
                ->sortBy('distance_km')
                ->first();

            if ($nearest && $nearest['organization'] instanceof Organization) {
                return $nearest['organization'];
            }
        }

        $activeOrgs = Organization::where('status', 'active')->limit(2)->get();

        return $activeOrgs->count() === 1 ? $activeOrgs->first() : null;
    }

    private function normalizeResources(mixed $resources): ?array
    {
        if (! is_array($resources)) {
            return null;
        }

        $cleaned = array_values(array_unique(array_filter(array_map(
            fn ($item) => strtolower(trim((string) $item)),
            $resources
        ))));

        return $cleaned === [] ? null : $cleaned;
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
