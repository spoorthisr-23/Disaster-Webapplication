<?php

namespace App\Services;

use App\Models\EmergencyRequest;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerAssignment;
use App\Support\GeoDistance;
use Illuminate\Support\Carbon;

class NearbyVolunteerService
{
    private const BUSY_ASSIGNMENT_STATUSES = [
        'assigned',
        'accepted',
        'in_progress',
        'busy',
        'offline',
        'unavailable',
    ];

    private const ACTIVE_RESCUE_STATUSES = ['assigned', 'accepted', 'in_progress'];

    public function __construct(private readonly VolunteerVerificationService $verificationService)
    {
    }

    /**
     * Find ranked eligible nearby volunteers for a specific EmergencyRequest.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function findNearbyForSos(EmergencyRequest $sos, User $actor, array $options = []): array
    {
        if (! $this->hasValidCoords($sos->latitude, $sos->longitude)) {
            throw new \InvalidArgumentException('This emergency SOS request does not have valid GPS coordinates.');
        }

        $sos->loadMissing('shelter');

        return $this->findNearbyForCoordinates(
            (float) $sos->latitude,
            (float) $sos->longitude,
            $actor,
            array_merge($options, [
                'emergency_request' => $sos,
            ])
        );
    }

    /**
     * Find ranked eligible volunteers near the provided target coordinates within role scope.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function findNearbyForCoordinates(float $targetLat, float $targetLng, User $actor, array $options = []): array
    {
        $maxRadius = max(10.0, (float) config('disaster.nearby_volunteer_max_radius_km', 500.0));
        $defaultRadius = (float) config('disaster.nearby_volunteer_default_radius_km', 50.0);
        $radiusKm = isset($options['radius_km']) && $options['radius_km'] !== null
            ? min($maxRadius, max(1.0, (float) $options['radius_km']))
            : $defaultRadius;

        $configuredFreshness = max(1, (int) config('disaster.volunteer_location_freshness_minutes', 30));
        $freshnessMinutes = isset($options['freshness_minutes']) && $options['freshness_minutes'] !== null
            ? min(1440, max(1, (int) $options['freshness_minutes']))
            : $configuredFreshness;

        $defaultLimit = max(1, (int) config('disaster.nearby_volunteer_default_limit', 25));
        $limit = isset($options['limit']) && $options['limit'] !== null
            ? min(100, max(1, (int) $options['limit']))
            : $defaultLimit;

        $skillFilter = isset($options['skill']) && trim((string) $options['skill']) !== ''
            ? strtolower(trim((string) $options['skill']))
            : null;

        /** @var EmergencyRequest|null $sos */
        $sos = $options['emergency_request'] ?? null;

        $now = now();
        $freshCutoff = $now->copy()->subMinutes($freshnessMinutes);

        // Preload active emergency assignment volunteer IDs and active camp fallback shelters in batch
        $activeRescueVolunteerIds = VolunteerAssignment::where('assignment_type', 'emergency_request')
            ->whereIn('status', self::ACTIVE_RESCUE_STATUSES)
            ->pluck('volunteer_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $activeCampAssignments = VolunteerAssignment::with('shelter')
            ->where('assignment_type', 'relief_camp')
            ->whereIn('status', self::ACTIVE_RESCUE_STATUSES)
            ->orderByDesc('id')
            ->get()
            ->keyBy('volunteer_id');

        $campContext = null;
        if ($actor->isCampAdmin()) {
            $campContext = Shelter::find((int) $actor->shelter_id);
            if (! $campContext) {
                throw new \InvalidArgumentException('Authenticated Camp Admin has no assigned relief camp.');
            }
        }

        $query = Volunteer::with(['user:id,name,email,is_active', 'organization:id,name', 'shelter']);

        if ($actor->isOrganization()) {
            $query->where('organization_id', (int) $actor->organization_id);
        } elseif (! $actor->isAdmin() && ! $actor->isCampAdmin()) {
            throw new \InvalidArgumentException('Unauthorized role for nearby volunteer identification.');
        }

        if (! empty($options['organization_id']) && $actor->isAdmin()) {
            $query->where('organization_id', (int) $options['organization_id']);
        }
        if (! empty($options['shelter_id']) && ! $actor->isCampAdmin()) {
            $query->where('shelter_id', (int) $options['shelter_id']);
        }

        $volunteers = $query->orderBy('volunteer_id')->get();

        $totalCandidates = 0;
        $excludedUnavailable = 0;
        $excludedMissingCoords = 0;
        $excludedOutdatedWithoutCamp = 0;
        $excludedOutsideRadius = 0;

        $eligible = [];

        foreach ($volunteers as $volunteer) {
            /** @var Volunteer $volunteer */
            if ($campContext && ! $this->verificationService->isVolunteerAuthorizedForCamp($volunteer, $campContext)) {
                continue;
            }

            $totalCandidates++;

            if ($skillFilter !== null && stripos((string) ($volunteer->skills ?? ''), $skillFilter) === false) {
                continue;
            }

            if (! $this->isEligibleVolunteer($volunteer, $activeRescueVolunteerIds)) {
                $excludedUnavailable++;
                continue;
            }

            // Resolve registered camp (direct shelter relation first, then active camp assignment)
            $registeredCamp = $volunteer->shelter ?? $activeCampAssignments->get($volunteer->volunteer_id)?->shelter;

            $locationResolution = $this->resolveVolunteerCoordinates($volunteer, $registeredCamp, $freshCutoff, $now);
            if ($locationResolution['usable'] !== true) {
                if ($locationResolution['gps_status'] === 'outdated') {
                    $excludedOutdatedWithoutCamp++;
                } else {
                    $excludedMissingCoords++;
                }
                continue;
            }

            $distanceKm = GeoDistance::haversineKm(
                $targetLat,
                $targetLng,
                $locationResolution['latitude'],
                $locationResolution['longitude']
            );

            if ($distanceKm > $radiusKm) {
                $excludedOutsideRadius++;
                continue;
            }

            $eligible[] = [
                'volunteer_id' => $volunteer->volunteer_id,
                'volunteer_code' => $volunteer->volunteer_code ?? ('VOL-' . $volunteer->volunteer_id),
                'name' => $volunteer->name,
                'phone' => $volunteer->phone,
                'skills' => $volunteer->skills,
                'experience_years' => (int) ($volunteer->experience_years ?? 0),
                'assignment_status' => $volunteer->assignment_status,
                'is_available' => (bool) $volunteer->is_available,
                'organization_id' => $volunteer->organization_id,
                'organization_name' => $volunteer->organization?->name,
                'shelter_id' => $registeredCamp?->shelter_id ?? $volunteer->shelter_id,
                'camp_name' => $registeredCamp?->shelter_name,
                'distance_km' => $distanceKm,
                'location_source' => $locationResolution['location_source'],
                'gps_status' => $locationResolution['gps_status'],
                'is_recommended' => false,
                'recommendation_reason' => null,
                'effective_location' => [
                    'latitude' => $locationResolution['latitude'],
                    'longitude' => $locationResolution['longitude'],
                    'label' => $locationResolution['label'],
                ],
                'last_gps' => [
                    'latitude' => $this->hasValidCoords($volunteer->current_latitude, $volunteer->current_longitude)
                        ? (float) $volunteer->current_latitude
                        : null,
                    'longitude' => $this->hasValidCoords($volunteer->current_latitude, $volunteer->current_longitude)
                        ? (float) $volunteer->current_longitude
                        : null,
                    'shared_at' => $volunteer->location_shared_at?->toIso8601String(),
                    'age_minutes' => $locationResolution['gps_age_minutes'],
                ],
                'registered_camp' => $registeredCamp ? [
                    'shelter_id' => $registeredCamp->shelter_id,
                    'shelter_name' => $registeredCamp->shelter_name,
                    'area' => $registeredCamp->area,
                    'latitude' => $this->hasValidCoords($registeredCamp->latitude, $registeredCamp->longitude)
                        ? (float) $registeredCamp->latitude
                        : null,
                    'longitude' => $this->hasValidCoords($registeredCamp->latitude, $registeredCamp->longitude)
                        ? (float) $registeredCamp->longitude
                        : null,
                ] : null,
            ];
        }

        usort($eligible, function (array $a, array $b): int {
            $cmp = $a['distance_km'] <=> $b['distance_km'];
            if ($cmp !== 0) {
                return $cmp;
            }

            $aLive = $a['location_source'] === 'live_gps' ? 0 : 1;
            $bLive = $b['location_source'] === 'live_gps' ? 0 : 1;

            return $aLive <=> $bLive ?: ($a['volunteer_id'] <=> $b['volunteer_id']);
        });

        $ranked = array_slice($eligible, 0, $limit);
        $recommendedVolunteer = null;

        if ($ranked !== []) {
            $sourceLabel = $ranked[0]['location_source'] === 'live_gps'
                ? 'Live GPS'
                : 'Registered Camp Fallback';
            $ranked[0]['is_recommended'] = true;
            $ranked[0]['recommendation_reason'] = sprintf(
                'Closest available volunteer (%s km away via %s).',
                $ranked[0]['distance_km'],
                $sourceLabel
            );
            $recommendedVolunteer = $ranked[0];
        }

        return [
            'target' => [
                'emergency_request_id' => $sos?->id,
                'tracking_code' => $sos?->request_number,
                'emergency_type' => $sos ? ($sos->emergency_type ?? $sos->request_type ?? 'SOS') : null,
                'priority' => $sos?->priority,
                'latitude' => $targetLat,
                'longitude' => $targetLng,
                'location_name' => $sos?->location_name,
                'shelter_id' => $sos?->shelter_id ?? $campContext?->shelter_id,
                'camp_name' => $sos?->shelter?->shelter_name ?? $campContext?->shelter_name,
            ],
            'criteria' => [
                'radius_km' => $radiusKm,
                'freshness_minutes' => $freshnessMinutes,
                'cutoff_at' => $freshCutoff->toIso8601String(),
                'skill_filter' => $skillFilter,
                'total_candidates_checked' => $totalCandidates,
                'excluded_unavailable' => $excludedUnavailable,
                'excluded_missing_coordinates' => $excludedMissingCoords,
                'excluded_outdated_without_camp' => $excludedOutdatedWithoutCamp,
                'excluded_outside_radius' => $excludedOutsideRadius,
                'returned_count' => count($ranked),
            ],
            'recommended_volunteer' => $recommendedVolunteer,
            'volunteers' => $ranked,
        ];
    }

    /**
     * @param  array<int, int>  $activeRescueVolunteerIds
     */
    private function isEligibleVolunteer(Volunteer $volunteer, array $activeRescueVolunteerIds): bool
    {
        if ($volunteer->user && $volunteer->user->is_active === false) {
            return false;
        }

        if (! (bool) $volunteer->is_available) {
            return false;
        }

        $status = strtolower(trim((string) ($volunteer->assignment_status ?? 'available')));
        if (in_array($status, self::BUSY_ASSIGNMENT_STATUSES, true)) {
            return false;
        }

        if (in_array((int) $volunteer->volunteer_id, $activeRescueVolunteerIds, true)) {
            return false;
        }

        return true;
    }

    /**
     * @return array{usable: bool, location_source: ?string, gps_status: string, latitude: ?float, longitude: ?float, label: ?string, gps_age_minutes: ?int}
     */
    private function resolveVolunteerCoordinates(
        Volunteer $volunteer,
        ?Shelter $registeredCamp,
        Carbon $freshCutoff,
        Carbon $now
    ): array {
        $hasGps = $this->hasValidCoords($volunteer->current_latitude, $volunteer->current_longitude);
        $sharedAt = $volunteer->location_shared_at;
        $gpsAgeMinutes = $sharedAt !== null ? max(0, (int) $sharedAt->diffInMinutes($now)) : null;

        $isGpsFresh = $hasGps
            && $sharedAt !== null
            && $sharedAt->greaterThanOrEqualTo($freshCutoff);

        if ($isGpsFresh) {
            return [
                'usable' => true,
                'location_source' => 'live_gps',
                'gps_status' => 'fresh',
                'latitude' => (float) $volunteer->current_latitude,
                'longitude' => (float) $volunteer->current_longitude,
                'label' => $gpsAgeMinutes === 0
                    ? 'Live GPS (just now)'
                    : "Live GPS ({$gpsAgeMinutes} min ago)",
                'gps_age_minutes' => $gpsAgeMinutes,
            ];
        }

        $gpsStatus = $hasGps ? 'outdated' : 'missing';

        if ($registeredCamp && $this->hasValidCoords($registeredCamp->latitude, $registeredCamp->longitude)) {
            $reason = $gpsStatus === 'outdated'
                ? ($gpsAgeMinutes !== null ? "GPS {$gpsAgeMinutes}m old" : 'GPS timestamp missing')
                : 'No live GPS';

            return [
                'usable' => true,
                'location_source' => 'camp_fallback',
                'gps_status' => $gpsStatus,
                'latitude' => (float) $registeredCamp->latitude,
                'longitude' => (float) $registeredCamp->longitude,
                'label' => "{$registeredCamp->shelter_name} ({$reason})",
                'gps_age_minutes' => $gpsAgeMinutes,
            ];
        }

        return [
            'usable' => false,
            'location_source' => null,
            'gps_status' => $gpsStatus,
            'latitude' => null,
            'longitude' => null,
            'label' => null,
            'gps_age_minutes' => $gpsAgeMinutes,
        ];
    }

    private function hasValidCoords(mixed $lat, mixed $lng): bool
    {
        return $lat !== null
            && $lng !== null
            && is_numeric($lat)
            && is_numeric($lng)
            && (float) $lat >= -90.0
            && (float) $lat <= 90.0
            && (float) $lng >= -180.0
            && (float) $lng <= 180.0;
    }
}
