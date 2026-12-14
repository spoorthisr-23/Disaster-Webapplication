<?php

namespace App\Services;

use App\Models\EmergencyRequest;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerAssignment;
use App\Services\Routing\RoadRouteResult;
use App\Services\Routing\RoadRoutingProviderInterface;
use App\Support\GeoDistance;
use Carbon\CarbonInterface;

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

    /**
     * Normalized relief skill groups shared for matching SOS needs to volunteer skills.
     *
     * @var array<string, array<int, string>>
     */
    private const SKILL_GROUPS = [
        'medical' => ['medical', 'first aid', 'first_aid', 'trauma', 'triage', 'nurse', 'doctor', 'medic', 'ambulance', 'paramedic', 'emt', 'health', 'injury'],
        'rescue' => ['rescue', 'evacuation', 'search', 'boat', 'swim', 'flood', 'fire', 'rope', 'extraction', 'cyclone'],
        'food' => ['food', 'ration', 'meal', 'kitchen', 'nutrition', 'feeding', 'blanket'],
        'water' => ['water', 'hydration', 'ors', 'purification', 'sanitation', 'hygiene'],
        'shelter' => ['shelter', 'tent', 'camp', 'housing', 'tarpaulin'],
        'transport' => ['transport', 'driver', 'driving', 'vehicle', 'truck', 'logistics', 'supply', 'delivery'],
        'communication' => ['radio', 'ham', 'communication', 'generator', 'electrical', 'power', 'solar'],
    ];

    public function __construct(
        private readonly VolunteerVerificationService $verificationService,
        private readonly RoadRoutingProviderInterface $routingProvider,
        private readonly ResourceCollectionService $resourceCollectionService,
    ) {
    }

    /**
     * Find ranked eligible nearby volunteers for a specific EmergencyRequest.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function findNearbyForSos(EmergencyRequest $sos, User $actor, array $options = []): array
    {
        $sosStatus = strtolower(trim((string) $sos->status));
        if (in_array($sosStatus, ['resolved', 'fulfilled', 'completed', 'rejected', 'cancelled'], true)) {
            throw new \InvalidArgumentException("Cannot search or recommend volunteers for a {$sosStatus} SOS request.");
        }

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
        if (! $this->hasValidCoords($targetLat, $targetLng)) {
            throw new \InvalidArgumentException('Target GPS coordinates are invalid.');
        }

        $params = $this->resolveQueryParams($options);
        /** @var EmergencyRequest|null $sos */
        $sos = $options['emergency_request'] ?? null;

        $expansionSteps = $this->buildRadiusSteps($params['radius_km'], $params['max_radius_km'], $params['expand_radius']);
        $evaluatedSteps = [];
        $activeParams = $params;
        $collected = null;

        foreach ($expansionSteps as $stepRadius) {
            $evaluatedSteps[] = $stepRadius;
            $activeParams = array_merge($params, ['radius_km' => $stepRadius]);
            $collected = $this->collectEligibleCandidates($targetLat, $targetLng, $actor, $activeParams, $sos, $options);

            if ($collected['candidates'] !== []) {
                break;
            }
        }

        $activeParams['initial_radius_km'] = $params['radius_km'];
        $activeParams['radius_expanded'] = $activeParams['radius_km'] > $params['radius_km'];
        $activeParams['expansion_steps'] = $evaluatedSteps;

        $routeStats = $this->enrichCandidatesWithRoadRoutes($collected['candidates'], $targetLat, $targetLng, $activeParams['limit']);

        $collectionPlan = $this->resourceCollectionService->resolveCollectionPlan($sos, $actor, $targetLat, $targetLng, $options);
        $withCollection = $this->resourceCollectionService->estimateForVolunteers($routeStats['candidates'], $collectionPlan);
        $deliveryStats = $this->applySmartDeliveryTotals($withCollection);
        $rankingResult = $this->rankAndRecommendCandidates($deliveryStats['candidates'], $activeParams['limit']);

        return $this->formatNearbyResponse(
            $targetLat,
            $targetLng,
            $activeParams,
            $sos,
            $collected['camp_context'],
            $collected['stats'],
            $routeStats,
            $collectionPlan,
            $deliveryStats,
            $rankingResult
        );
    }

    /**
     * @return array<int, float>
     */
    private function buildRadiusSteps(float $initialRadius, float $maxRadius, bool $expandRadius): array
    {
        if (! $expandRadius) {
            return [$initialRadius];
        }

        $steps = [$initialRadius];
        foreach ([100.0, 150.0, 200.0] as $tier) {
            if ($tier > $initialRadius && $tier <= $maxRadius) {
                $steps[] = $tier;
            }
        }

        return array_values(array_unique($steps));
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{radius_km: float, max_radius_km: float, expand_radius: bool, freshness_minutes: int, limit: int, skill_filter: ?string, now: CarbonInterface, fresh_cutoff: CarbonInterface}
     */
    private function resolveQueryParams(array $options): array
    {
        $maxRadius = max(10.0, (float) config('disaster.nearby_volunteer_max_radius_km', 500.0));
        $defaultRadius = (float) config('disaster.nearby_volunteer_default_radius_km', 50.0);
        $radiusKm = isset($options['radius_km']) && $options['radius_km'] !== null
            ? min($maxRadius, max(1.0, (float) $options['radius_km']))
            : $defaultRadius;
        $expandRadius = filter_var($options['expand_radius'] ?? false, FILTER_VALIDATE_BOOLEAN);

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

        $now = now();

        return [
            'radius_km' => $radiusKm,
            'max_radius_km' => $maxRadius,
            'expand_radius' => $expandRadius,
            'freshness_minutes' => $freshnessMinutes,
            'limit' => $limit,
            'skill_filter' => $skillFilter,
            'now' => $now,
            'fresh_cutoff' => $now->copy()->subMinutes($freshnessMinutes),
        ];
    }

    /**
     * @param  array{radius_km: float, freshness_minutes: int, limit: int, skill_filter: ?string, now: CarbonInterface, fresh_cutoff: CarbonInterface}  $params
     * @param  array<string, mixed>  $options
     * @return array{candidates: array<int, array<string, mixed>>, camp_context: ?Shelter, stats: array<string, int>}
     */
    private function collectEligibleCandidates(
        float $targetLat,
        float $targetLng,
        User $actor,
        array $params,
        ?EmergencyRequest $sos,
        array $options
    ): array {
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

        $stats = [
            'total_candidates' => 0,
            'excluded_unavailable' => 0,
            'excluded_missing_coords' => 0,
            'excluded_outdated_without_camp' => 0,
            'excluded_outside_radius' => 0,
        ];
        $candidates = [];

        foreach ($query->orderBy('volunteer_id')->get() as $volunteer) {
            /** @var Volunteer $volunteer */
            if ($campContext && ! $this->verificationService->isVolunteerAuthorizedForCamp($volunteer, $campContext)) {
                continue;
            }

            $stats['total_candidates']++;

            if ($params['skill_filter'] !== null && stripos((string) ($volunteer->skills ?? ''), $params['skill_filter']) === false) {
                continue;
            }

            if (! $this->isEligibleVolunteer($volunteer, $activeRescueVolunteerIds)) {
                $stats['excluded_unavailable']++;
                continue;
            }

            $registeredCamp = $volunteer->shelter ?? $activeCampAssignments->get($volunteer->volunteer_id)?->shelter;
            $locationResolution = $this->resolveVolunteerCoordinates(
                $volunteer,
                $registeredCamp,
                $params['fresh_cutoff'],
                $params['now']
            );

            if ($locationResolution['usable'] !== true) {
                $key = $locationResolution['gps_status'] === 'outdated'
                    ? 'excluded_outdated_without_camp'
                    : 'excluded_missing_coords';
                $stats[$key]++;
                continue;
            }

            $distanceKm = GeoDistance::haversineKm(
                $targetLat,
                $targetLng,
                $locationResolution['latitude'],
                $locationResolution['longitude']
            );

            if ($distanceKm > $params['radius_km']) {
                $stats['excluded_outside_radius']++;
                continue;
            }

            $skillEval = $this->evaluateSkillMatch($volunteer, $sos, $params['skill_filter']);
            $candidates[] = $this->buildCandidateEntry($volunteer, $registeredCamp, $locationResolution, $distanceKm, $skillEval);
        }

        return [
            'candidates' => $candidates,
            'camp_context' => $campContext,
            'stats' => $stats,
        ];
    }

    /**
     * @param  array<string, mixed>  $locationResolution
     * @param  array{has_skill_requirement: bool, skill_match: bool, matched_skills: array<int, string>}  $skillEval
     * @return array<string, mixed>
     */
    private function buildCandidateEntry(
        Volunteer $volunteer,
        ?Shelter $registeredCamp,
        array $locationResolution,
        float $distanceKm,
        array $skillEval
    ): array {
        $effectiveLocation = [
            'latitude' => $locationResolution['latitude'],
            'longitude' => $locationResolution['longitude'],
            'label' => $locationResolution['label'],
        ];

        return [
            'volunteer_id' => $volunteer->volunteer_id,
            'volunteer_code' => $volunteer->volunteer_code ?? ('VOL-' . $volunteer->volunteer_id),
            'name' => $volunteer->name,
            'volunteer_name' => $volunteer->name,
            'phone' => $volunteer->phone,
            'skills' => $volunteer->skills,
            'skill_match' => $skillEval['skill_match'],
            'matched_skills' => $skillEval['matched_skills'],
            'experience_years' => (int) ($volunteer->experience_years ?? 0),
            'assignment_status' => $volunteer->assignment_status,
            'is_available' => (bool) $volunteer->is_available,
            'organization_id' => $volunteer->organization_id,
            'organization_name' => $volunteer->organization?->name,
            'shelter_id' => $registeredCamp?->shelter_id ?? $volunteer->shelter_id,
            'camp_name' => $registeredCamp?->shelter_name,
            'distance_km' => $distanceKm,
            'road_distance_km' => null,
            'estimated_travel_time_minutes' => null,
            'estimated_travel_time_seconds' => null,
            'routing_provider' => $this->routingProvider->providerName(),
            'route_status' => RoadRouteResult::STATUS_UNAVAILABLE,
            'route_failure_reason' => null,
            'recommendation_rank' => null,
            'location_source' => $locationResolution['location_source'],
            'gps_status' => $locationResolution['gps_status'],
            'is_recommended' => false,
            'recommendation_reason' => null,
            'current_location' => $effectiveLocation,
            'effective_location' => $effectiveLocation,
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
            '_has_skill_requirement' => $skillEval['has_skill_requirement'],
            '_raw_duration_seconds' => null,
            '_raw_distance_meters' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, int>  $stats
     * @param  array<string, mixed>  $routeStats
     * @param  array<string, mixed>  $collectionPlan
     * @param  array<string, mixed>  $deliveryStats
     * @param  array<string, mixed>  $rankingResult
     * @return array<string, mixed>
     */
    private function formatNearbyResponse(
        float $targetLat,
        float $targetLng,
        array $params,
        ?EmergencyRequest $sos,
        ?Shelter $campContext,
        array $stats,
        array $routeStats,
        array $collectionPlan,
        array $deliveryStats,
        array $rankingResult
    ): array {
        /** @var RoadRouteResult|null $campToSosRoute */
        $campToSosRoute = $collectionPlan['camp_to_sos_route'];
        $ranked = $rankingResult['ranked'];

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
                'radius_km' => $params['radius_km'],
                'search_radius_km' => $params['radius_km'],
                'initial_radius_km' => $params['initial_radius_km'] ?? $params['radius_km'],
                'radius_expanded' => (bool) ($params['radius_expanded'] ?? false),
                'expansion_steps' => $params['expansion_steps'] ?? [$params['radius_km']],
                'freshness_minutes' => $params['freshness_minutes'],
                'cutoff_at' => $params['fresh_cutoff']->toIso8601String(),
                'skill_filter' => $params['skill_filter'],
                'routing_provider' => $this->routingProvider->providerName(),
                'live_traffic_supported' => false,
                'ranking_strategy' => 'smart_total_delivery_time',
                'delivery_time_formula' => 'road_travel_time (volunteer -> sos) + resource_collection_time (volunteer -> collection_camp + handling)',
                'sequential_response_formula' => 'volunteer -> collection_camp + handling + collection_camp -> sos (available in total_estimated_response_minutes)',
                'total_candidates_checked' => $stats['total_candidates'],
                'excluded_unavailable' => $stats['excluded_unavailable'],
                'excluded_missing_coordinates' => $stats['excluded_missing_coords'],
                'excluded_outdated_without_camp' => $stats['excluded_outdated_without_camp'],
                'excluded_outside_radius' => $stats['excluded_outside_radius'],
                'routable_count' => $routeStats['routable_count'],
                'route_unavailable_count' => $routeStats['route_unavailable_count'],
                'complete_delivery_estimates_count' => $deliveryStats['complete_count'],
                'incomplete_delivery_estimates_count' => $deliveryStats['incomplete_count'],
                'returned_count' => count($ranked),
            ],
            'resource_collection' => [
                'status' => $collectionPlan['resource_availability_status'],
                'has_requested_resources' => $collectionPlan['has_requested_resources'],
                'collection_camp' => $collectionPlan['collection_camp'],
                'collection_handling_minutes' => $collectionPlan['collection_handling_minutes'],
                'total_requested_units' => $collectionPlan['total_requested_units'],
                'total_available_units' => $collectionPlan['total_available_units'],
                'total_shortage_units' => $collectionPlan['total_shortage_units'],
                'requested_resources' => $collectionPlan['requested_resources'],
                'camp_to_sos_travel_minutes' => $campToSosRoute && $campToSosRoute->isAvailable()
                    ? $campToSosRoute->travelTimeMinutes()
                    : null,
                'camp_to_sos_distance_km' => $campToSosRoute && $campToSosRoute->isAvailable()
                    ? $campToSosRoute->distanceKm()
                    : null,
            ],
            'recommended_volunteer' => $rankingResult['recommended_volunteer'],
            'volunteers' => $ranked,
        ];
    }

    /**
     * Evaluate whether a volunteer's skills match an SOS request's needs or explicit skill filter.
     *
     * @return array{has_skill_requirement: bool, skill_match: bool, matched_skills: array<int, string>}
     */
    private function evaluateSkillMatch(Volunteer $volunteer, ?EmergencyRequest $sos, ?string $skillFilter): array
    {
        $volunteerSkillsRaw = strtolower(trim((string) ($volunteer->skills ?? '')));
        $needSegments = [];

        if ($skillFilter !== null && $skillFilter !== '') {
            $needSegments[] = $skillFilter;
        }

        if ($sos) {
            if (is_array($sos->required_resources)) {
                foreach ($sos->required_resources as $res) {
                    if (is_string($res) && trim($res) !== '') {
                        $needSegments[] = strtolower(trim($res));
                    }
                }
            }
            foreach ([$sos->emergency_type, $sos->request_type, $sos->description] as $text) {
                if (is_string($text) && trim($text) !== '') {
                    $needSegments[] = strtolower(trim($text));
                }
            }
        }

        $combinedNeedText = trim(implode(' ', $needSegments));
        $requiredCategories = [];

        foreach (self::SKILL_GROUPS as $category => $keywords) {
            foreach ($keywords as $keyword) {
                if ($combinedNeedText !== '' && str_contains($combinedNeedText, $keyword)) {
                    $requiredCategories[$category] = $keywords;
                    break;
                }
            }
        }

        $hasSkillRequirement = $requiredCategories !== [] || ($skillFilter !== null && $skillFilter !== '');
        if (! $hasSkillRequirement || $volunteerSkillsRaw === '') {
            return [
                'has_skill_requirement' => $hasSkillRequirement,
                'skill_match' => false,
                'matched_skills' => [],
            ];
        }

        $matchedSkills = [];
        foreach ($requiredCategories as $category => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($volunteerSkillsRaw, $keyword)) {
                    $matchedSkills[] = $category;
                    break;
                }
            }
        }

        if ($skillFilter !== null && str_contains($volunteerSkillsRaw, $skillFilter) && ! in_array($skillFilter, $matchedSkills, true)) {
            $matchedSkills[] = $skillFilter;
        }

        $matchedSkills = array_values(array_unique($matchedSkills));

        return [
            'has_skill_requirement' => true,
            'skill_match' => $matchedSkills !== [],
            'matched_skills' => $matchedSkills,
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
     * Enrich candidate volunteers with concurrent OSRM road travel times and distances.
     *
     * @param  array<int, array<string, mixed>>  $candidates
     * @return array{candidates: array<int, array<string, mixed>>, routable_count: int, route_unavailable_count: int}
     */
    private function enrichCandidatesWithRoadRoutes(
        array $candidates,
        float $targetLat,
        float $targetLng,
        int $limit
    ): array {
        $maxRoutingCandidates = max($limit, (int) config('routing.max_candidates', 25));
        if (count($candidates) > $maxRoutingCandidates) {
            usort($candidates, fn (array $a, array $b): int => $a['distance_km'] <=> $b['distance_km']);
            $candidates = array_slice($candidates, 0, $maxRoutingCandidates);
        }

        $origins = [];
        foreach ($candidates as $idx => $candidate) {
            $origins[$idx] = [
                'latitude' => $candidate['current_location']['latitude'],
                'longitude' => $candidate['current_location']['longitude'],
            ];
        }

        $routeResults = $this->routingProvider->routeBatch($origins, $targetLat, $targetLng);
        $routableCount = 0;
        $routeUnavailableCount = 0;

        foreach ($candidates as $idx => &$candidate) {
            /** @var RoadRouteResult|null $route */
            $route = $routeResults[$idx] ?? null;
            if ($route && $route->isAvailable()) {
                $routableCount++;
                $candidate['road_distance_km'] = $route->distanceKm();
                $candidate['estimated_travel_time_minutes'] = $route->travelTimeMinutes();
                $candidate['estimated_travel_time_seconds'] = $route->travelTimeSeconds();
                $candidate['routing_provider'] = $route->provider;
                $candidate['route_status'] = $route->routeStatus;
                $candidate['route_failure_reason'] = null;
                $candidate['_raw_duration_seconds'] = $route->durationSeconds;
                $candidate['_raw_distance_meters'] = $route->distanceMeters;
            } else {
                $routeUnavailableCount++;
                $candidate['routing_provider'] = $route?->provider ?? $this->routingProvider->providerName();
                $candidate['route_status'] = RoadRouteResult::STATUS_UNAVAILABLE;
                $candidate['route_failure_reason'] = $route?->failureReason ?? 'provider_unavailable';
            }
        }
        unset($candidate);

        return [
            'candidates' => $candidates,
            'routable_count' => $routableCount,
            'route_unavailable_count' => $routeUnavailableCount,
        ];
    }

    /**
     * Calculate Phase 7 Total Estimated Delivery Time = Road Travel Time + Resource Collection Time.
     *
     * @param  array<int, array<string, mixed>>  $candidates
     * @return array{candidates: array<int, array<string, mixed>>, complete_count: int, incomplete_count: int}
     */
    private function applySmartDeliveryTotals(array $candidates): array
    {
        $completeCount = 0;
        $incompleteCount = 0;

        foreach ($candidates as &$candidate) {
            $rawRoadSec = $candidate['_raw_duration_seconds'];
            $rawCollSec = $candidate['_raw_collection_seconds'] ?? null;

            $candidate['road_travel_time_minutes'] = $candidate['estimated_travel_time_minutes'];
            $candidate['road_travel_time_seconds'] = $candidate['estimated_travel_time_seconds'];
            $candidate['resource_collection_time_minutes'] = $candidate['estimated_collection_time_minutes'];
            $candidate['resource_collection_time_seconds'] = $candidate['estimated_collection_time_seconds'];

            if ($rawRoadSec !== null && $rawCollSec !== null) {
                $rawDeliverySec = (float) $rawRoadSec + (float) $rawCollSec;
                $candidate['delivery_estimate_status'] = 'estimate_available';
                $candidate['total_estimated_delivery_time_seconds'] = (int) round($rawDeliverySec);
                $candidate['total_estimated_delivery_time_minutes'] = round($rawDeliverySec / 60, 1);
                $candidate['_raw_total_delivery_seconds'] = $rawDeliverySec;
                $completeCount++;
            } else {
                $candidate['delivery_estimate_status'] = 'estimate_unavailable';
                $candidate['total_estimated_delivery_time_seconds'] = null;
                $candidate['total_estimated_delivery_time_minutes'] = null;
                $candidate['_raw_total_delivery_seconds'] = null;
                $incompleteCount++;
            }
        }
        unset($candidate);

        return [
            'candidates' => $candidates,
            'complete_count' => $completeCount,
            'incomplete_count' => $incompleteCount,
        ];
    }

    /**
     * Rank candidates lowest-to-highest by total delivery time and select the top recommendation.
     *
     * @param  array<int, array<string, mixed>>  $candidates
     * @return array{ranked: array<int, array<string, mixed>>, recommended_volunteer: ?array<string, mixed>}
     */
    private function rankAndRecommendCandidates(array $candidates, int $limit): array
    {
        usort($candidates, function (array $a, array $b): int {
            $aRoutable = $a['route_status'] === RoadRouteResult::STATUS_AVAILABLE ? 0 : 1;
            $bRoutable = $b['route_status'] === RoadRouteResult::STATUS_AVAILABLE ? 0 : 1;
            if ($aRoutable !== $bRoutable) {
                return $aRoutable <=> $bRoutable;
            }

            $aComplete = $a['delivery_estimate_status'] === 'estimate_available' ? 0 : 1;
            $bComplete = $b['delivery_estimate_status'] === 'estimate_available' ? 0 : 1;
            if ($aComplete !== $bComplete) {
                return $aComplete <=> $bComplete;
            }

            if ($aComplete === 0) {
                $deliveryCmp = $a['_raw_total_delivery_seconds'] <=> $b['_raw_total_delivery_seconds'];
                if ($deliveryCmp !== 0) {
                    return $deliveryCmp;
                }
            }

            if ($a['_has_skill_requirement'] || $b['_has_skill_requirement']) {
                $aSkill = $a['skill_match'] ? 0 : 1;
                $bSkill = $b['skill_match'] ? 0 : 1;
                if ($aSkill !== $bSkill) {
                    return $aSkill <=> $bSkill;
                }
            }

            if ($aRoutable === 0) {
                $durCmp = $a['_raw_duration_seconds'] <=> $b['_raw_duration_seconds'];
                if ($durCmp !== 0) {
                    return $durCmp;
                }

                $distCmp = $a['_raw_distance_meters'] <=> $b['_raw_distance_meters'];
                if ($distCmp !== 0) {
                    return $distCmp;
                }
            }

            $aLive = $a['location_source'] === 'live_gps' ? 0 : 1;
            $bLive = $b['location_source'] === 'live_gps' ? 0 : 1;

            return $aLive <=> $bLive ?: ($a['volunteer_id'] <=> $b['volunteer_id']);
        });

        $ranked = array_slice($candidates, 0, $limit);
        $rankCounter = 1;
        foreach ($ranked as &$item) {
            $item['recommendation_rank'] = $item['route_status'] === RoadRouteResult::STATUS_AVAILABLE
                ? $rankCounter++
                : null;
            unset(
                $item['_has_skill_requirement'],
                $item['_raw_duration_seconds'],
                $item['_raw_distance_meters'],
                $item['_raw_collection_seconds'],
                $item['_raw_total_response_seconds'],
                $item['_raw_total_delivery_seconds']
            );
        }
        unset($item);

        $recommendedVolunteer = null;
        if ($ranked !== [] && $ranked[0]['route_status'] === RoadRouteResult::STATUS_AVAILABLE) {
            $sourceLabel = $ranked[0]['location_source'] === 'live_gps'
                ? 'Live GPS'
                : 'Registered Camp Fallback';
            $skillNote = $ranked[0]['skill_match'] && $ranked[0]['matched_skills'] !== []
                ? '; Skill Match: ' . implode(', ', $ranked[0]['matched_skills'])
                : '';

            $ranked[0]['is_recommended'] = true;
            $ranked[0]['recommendation_reason'] = $ranked[0]['delivery_estimate_status'] === 'estimate_available'
                ? sprintf(
                    'Lowest total delivery time (%s min = %s min road + %s min collection via %s%s).',
                    $ranked[0]['total_estimated_delivery_time_minutes'],
                    $ranked[0]['road_travel_time_minutes'],
                    $ranked[0]['resource_collection_time_minutes'],
                    $sourceLabel,
                    $skillNote
                )
                : sprintf(
                    'Fastest available road route (%s min road via %s; resource collection estimate unavailable%s).',
                    $ranked[0]['road_travel_time_minutes'],
                    $sourceLabel,
                    $skillNote
                );
            $recommendedVolunteer = $ranked[0];
        }

        return [
            'ranked' => $ranked,
            'recommended_volunteer' => $recommendedVolunteer,
        ];
    }

    /**
     * @return array{usable: bool, location_source: ?string, gps_status: string, latitude: ?float, longitude: ?float, label: ?string, gps_age_minutes: ?int}
     */
    private function resolveVolunteerCoordinates(
        Volunteer $volunteer,
        ?Shelter $registeredCamp,
        CarbonInterface $freshCutoff,
        CarbonInterface $now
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
        if ($lat === null || $lng === null || ! is_numeric($lat) || ! is_numeric($lng)) {
            return false;
        }

        $latF = (float) $lat;
        $lngF = (float) $lng;

        return is_finite($latF)
            && is_finite($lngF)
            && $latF >= -90.0
            && $latF <= 90.0
            && $lngF >= -180.0
            && $lngF <= 180.0;
    }
}
