<?php

namespace App\Services;

use App\Models\CampInventory;
use App\Models\EmergencyRequest;
use App\Models\Shelter;
use App\Models\User;
use App\Services\Routing\RoadRouteResult;
use App\Services\Routing\RoadRoutingProviderInterface;
use App\Support\GeoDistance;

class ResourceCollectionService
{
    public const AVAILABILITY_AVAILABLE = 'available';
    public const AVAILABILITY_INSUFFICIENT = 'insufficient';
    public const AVAILABILITY_UNAVAILABLE = 'unavailable';
    public const AVAILABILITY_NOT_REQUIRED = 'not_required';

    /**
     * Normalized resource keyword groups mapping SOS requests to camp inventory items/categories.
     *
     * @var array<string, array<int, string>>
     */
    private const RESOURCE_GROUPS = [
        'medical' => ['medical', 'first aid', 'first_aid', 'trauma', 'medicine', 'bandage', 'ors', 'kit', 'health'],
        'water' => ['water', 'drinking', 'hydration', 'purification', 'bottle'],
        'food' => ['food', 'ration', 'mre', 'meal', 'nutrition', 'grain', 'biscuit'],
        'blankets' => ['blanket', 'blankets', 'bedding', 'warmth', 'foil', 'clothes', 'clothing'],
        'sanitation' => ['sanitation', 'hygiene', 'soap', 'kit', 'toilet', 'clean'],
        'shelter' => ['shelter', 'tent', 'tarpaulin', 'tarp', 'mattress'],
        'rescue' => ['rescue', 'rope', 'boat', 'torch', 'flashlight', 'life jacket', 'helmet'],
        'power' => ['power', 'generator', 'battery', 'solar', 'fuel', 'charging'],
    ];

    public function __construct(private readonly RoadRoutingProviderInterface $routingProvider)
    {
    }

    /**
     * Extract normalized resource requests and target quantities from an SOS request or query options.
     *
     * @param  array<string, mixed>  $options
     * @return array<int, array{key: string, label: string, requested_quantity: int}>
     */
    public function extractRequestedResources(?EmergencyRequest $sos, array $options = []): array
    {
        $rawList = null;
        if (! empty($options['required_resources']) && is_array($options['required_resources'])) {
            $rawList = $options['required_resources'];
        } elseif ($sos && is_array($sos->required_resources)) {
            $rawList = $sos->required_resources;
        }

        if (! is_array($rawList) || $rawList === []) {
            return [];
        }

        $peopleAffected = max(1, (int) ($options['people_affected'] ?? $sos?->people_affected ?? 1));
        $unitsPerPerson = max(1, (int) config('resource_collection.default_units_per_person', 1));
        $defaultQuantity = $peopleAffected * $unitsPerPerson;

        $explicitQuantities = [];
        if (! empty($options['resource_quantities']) && is_array($options['resource_quantities'])) {
            foreach ($options['resource_quantities'] as $k => $v) {
                if (is_string($k) && is_numeric($v)) {
                    $explicitQuantities[strtolower(trim($k))] = max(1, (int) $v);
                }
            }
        }

        $seen = [];
        $items = [];
        foreach ($rawList as $entry) {
            if (! is_string($entry)) {
                continue;
            }
            $label = trim($entry);
            if ($label === '') {
                continue;
            }
            $key = strtolower($label);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $qty = $explicitQuantities[$key] ?? $defaultQuantity;
            $items[] = [
                'key' => $key,
                'label' => $label,
                'requested_quantity' => max(1, (int) $qty),
            ];
        }

        return $items;
    }

    /**
     * Identify the best authorized camp inventory matching requested SOS resources.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function resolveCollectionPlan(
        ?EmergencyRequest $sos,
        User $actor,
        float $targetLat,
        float $targetLng,
        array $options = []
    ): array {
        $requested = $this->extractRequestedResources($sos, $options);
        if ($requested === []) {
            return [
                'resource_availability_status' => self::AVAILABILITY_NOT_REQUIRED,
                'has_requested_resources' => false,
                'collection_camp' => null,
                'collection_handling_minutes' => 0.0,
                'requested_resources' => [],
                'total_requested_units' => 0,
                'total_available_units' => 0,
                'total_shortage_units' => 0,
                'camp_to_sos_route' => null,
            ];
        }

        $candidateShelters = $this->loadAuthorizedCandidateCamps($sos, $actor, $options);
        $totalRequestedUnits = array_sum(array_column($requested, 'requested_quantity'));

        if ($candidateShelters->isEmpty()) {
            return $this->buildUnavailablePlan($requested, $totalRequestedUnits);
        }

        $inventoriesByShelter = CampInventory::with('resource')
            ->whereIn('shelter_id', $candidateShelters->pluck('shelter_id')->all())
            ->where('quantity', '>', 0)
            ->get()
            ->groupBy('shelter_id');

        $sosShelterId = $sos?->shelter_id ? (int) $sos->shelter_id : null;
        $evaluatedCamps = [];

        foreach ($candidateShelters as $shelter) {
            /** @var Shelter $shelter */
            $invRows = $inventoriesByShelter->get($shelter->shelter_id, collect());
            $evaluation = $this->evaluateCampInventory($shelter, $invRows->all(), $requested);

            if ($evaluation['total_collectable_units'] <= 0) {
                continue;
            }

            $distanceToSos = $this->hasValidCoords($shelter->latitude, $shelter->longitude)
                ? GeoDistance::haversineKm($targetLat, $targetLng, (float) $shelter->latitude, (float) $shelter->longitude)
                : INF;

            $evaluatedCamps[] = [
                'shelter' => $shelter,
                'is_sos_assigned_camp' => $sosShelterId !== null && (int) $shelter->shelter_id === $sosShelterId,
                'distance_to_sos_km' => $distanceToSos,
                'fulfilled_items_count' => $evaluation['fulfilled_items_count'],
                'partial_items_count' => $evaluation['partial_items_count'],
                'total_collectable_units' => $evaluation['total_collectable_units'],
                'total_shortage_units' => $evaluation['total_shortage_units'],
                'items' => $evaluation['items'],
            ];
        }

        if ($evaluatedCamps === []) {
            return $this->buildUnavailablePlan($requested, $totalRequestedUnits);
        }

        usort($evaluatedCamps, function (array $a, array $b): int {
            $aFull = $a['total_shortage_units'] === 0 ? 0 : 1;
            $bFull = $b['total_shortage_units'] === 0 ? 0 : 1;
            if ($aFull !== $bFull) {
                return $aFull <=> $bFull;
            }

            // When both satisfy fully, SOS's assigned camp always takes precedence
            if ($aFull === 0 && $a['is_sos_assigned_camp'] !== $b['is_sos_assigned_camp']) {
                return $a['is_sos_assigned_camp'] ? -1 : 1;
            }

            if ($a['fulfilled_items_count'] !== $b['fulfilled_items_count']) {
                return $b['fulfilled_items_count'] <=> $a['fulfilled_items_count'];
            }

            if ($a['total_collectable_units'] !== $b['total_collectable_units']) {
                return $b['total_collectable_units'] <=> $a['total_collectable_units'];
            }

            if ($a['is_sos_assigned_camp'] !== $b['is_sos_assigned_camp']) {
                return $a['is_sos_assigned_camp'] ? -1 : 1;
            }

            $distCmp = $a['distance_to_sos_km'] <=> $b['distance_to_sos_km'];
            if ($distCmp !== 0) {
                return $distCmp;
            }

            return $a['shelter']->shelter_id <=> $b['shelter']->shelter_id;
        });

        $best = $evaluatedCamps[0];
        /** @var Shelter $bestShelter */
        $bestShelter = $best['shelter'];
        $status = $best['total_shortage_units'] === 0
            ? self::AVAILABILITY_AVAILABLE
            : self::AVAILABILITY_INSUFFICIENT;

        $handlingMinutes = $this->calculateHandlingMinutes(
            $best['partial_items_count'],
            $best['total_collectable_units']
        );

        $campToSosRoute = null;
        if ($this->hasValidCoords($bestShelter->latitude, $bestShelter->longitude)) {
            $campToSosDist = GeoDistance::haversineKm(
                (float) $bestShelter->latitude,
                (float) $bestShelter->longitude,
                $targetLat,
                $targetLng
            );
            $thresholdKm = (float) config('resource_collection.at_camp_threshold_km', 0.2);
            if ($campToSosDist <= $thresholdKm) {
                $campToSosRoute = RoadRouteResult::available($this->routingProvider->providerName(), 0.0, 0.0);
            } else {
                $campToSosRoute = $this->routingProvider->route(
                    (float) $bestShelter->latitude,
                    (float) $bestShelter->longitude,
                    $targetLat,
                    $targetLng
                );
            }
        }

        return [
            'resource_availability_status' => $status,
            'has_requested_resources' => true,
            'collection_camp' => [
                'shelter_id' => $bestShelter->shelter_id,
                'shelter_name' => $bestShelter->shelter_name,
                'area' => $bestShelter->area,
                'latitude' => $this->hasValidCoords($bestShelter->latitude, $bestShelter->longitude)
                    ? (float) $bestShelter->latitude
                    : null,
                'longitude' => $this->hasValidCoords($bestShelter->latitude, $bestShelter->longitude)
                    ? (float) $bestShelter->longitude
                    : null,
                'is_sos_assigned_camp' => $best['is_sos_assigned_camp'],
                'organization_id' => $bestShelter->organization_id,
            ],
            'collection_handling_minutes' => $handlingMinutes,
            'requested_resources' => $best['items'],
            'total_requested_units' => $totalRequestedUnits,
            'total_available_units' => $best['total_collectable_units'],
            'total_shortage_units' => $best['total_shortage_units'],
            'camp_to_sos_route' => $campToSosRoute,
        ];
    }

    /**
     * Compute per-volunteer resource collection travel & handling times.
     *
     * @param  array<int, array<string, mixed>>  $candidates
     * @param  array<string, mixed>  $collectionPlan
     * @return array<int, array<string, mixed>>
     */
    public function estimateForVolunteers(array $candidates, array $collectionPlan): array
    {
        if ($candidates === []) {
            return [];
        }

        $status = $collectionPlan['resource_availability_status'];
        $collectionCamp = $collectionPlan['collection_camp'];
        $handlingMinutes = $collectionPlan['collection_handling_minutes'];
        /** @var RoadRouteResult|null $campToSosRoute */
        $campToSosRoute = $collectionPlan['camp_to_sos_route'];

        if ($status === self::AVAILABILITY_NOT_REQUIRED) {
            return $this->applyNotRequiredEstimates($candidates);
        }

        if ($status === self::AVAILABILITY_UNAVAILABLE || $collectionCamp === null) {
            return $this->applyUnavailableEstimates($candidates, $collectionPlan);
        }

        $campLat = $collectionCamp['latitude'] ?? null;
        $campLng = $collectionCamp['longitude'] ?? null;
        $campId = (int) $collectionCamp['shelter_id'];
        $thresholdKm = (float) config('resource_collection.at_camp_threshold_km', 0.2);

        $originsToRoute = [];
        $atCampFlags = [];

        foreach ($candidates as $idx => $candidate) {
            $volLat = $candidate['current_location']['latitude'] ?? null;
            $volLng = $candidate['current_location']['longitude'] ?? null;

            $isSameCampFallback = $candidate['location_source'] === 'camp_fallback'
                && (int) ($candidate['shelter_id'] ?? 0) === $campId;

            $distToCampKm = ($this->hasValidCoords($volLat, $volLng) && $this->hasValidCoords($campLat, $campLng))
                ? GeoDistance::haversineKm((float) $volLat, (float) $volLng, (float) $campLat, (float) $campLng)
                : INF;

            if ($isSameCampFallback || $distToCampKm <= $thresholdKm) {
                $atCampFlags[$idx] = true;
            } else {
                $atCampFlags[$idx] = false;
                $originsToRoute[$idx] = [
                    'latitude' => $volLat,
                    'longitude' => $volLng,
                ];
            }
        }

        $legResults = $originsToRoute !== [] && $this->hasValidCoords($campLat, $campLng)
            ? $this->routingProvider->routeBatch($originsToRoute, $campLat, $campLng)
            : [];

        $handlingSeconds = (float) $handlingMinutes * 60.0;
        $campToSosSeconds = ($campToSosRoute && $campToSosRoute->isAvailable())
            ? (float) $campToSosRoute->durationSeconds
            : null;

        foreach ($candidates as $idx => &$candidate) {
            $candidate['assigned_collection_camp'] = $collectionCamp;
            $candidate['resource_availability_status'] = $status;
            $candidate['requested_resources_summary'] = $collectionPlan['requested_resources'];
            $candidate['collection_handling_minutes'] = $handlingMinutes;

            if ($atCampFlags[$idx]) {
                $totalCollectionSec = (int) round($handlingSeconds);
                $candidate['collection_route_status'] = 'at_camp';
                $candidate['volunteer_to_collection_camp_km'] = 0.0;
                $candidate['volunteer_to_collection_camp_minutes'] = 0.0;
                $candidate['estimated_collection_time_seconds'] = $totalCollectionSec;
                $candidate['estimated_collection_time_minutes'] = round($totalCollectionSec / 60, 1);
                $candidate['total_estimated_response_minutes'] = $campToSosSeconds !== null
                    ? round(($totalCollectionSec + $campToSosSeconds) / 60, 1)
                    : null;
                $candidate['_raw_collection_seconds'] = $handlingSeconds;
                $candidate['_raw_total_response_seconds'] = $campToSosSeconds !== null
                    ? ($handlingSeconds + $campToSosSeconds)
                    : null;
                continue;
            }

            /** @var RoadRouteResult|null $leg */
            $leg = $legResults[$idx] ?? null;
            if (! $leg || ! $leg->isAvailable()) {
                $candidate['collection_route_status'] = RoadRouteResult::STATUS_UNAVAILABLE;
                $candidate['volunteer_to_collection_camp_km'] = null;
                $candidate['volunteer_to_collection_camp_minutes'] = null;
                $candidate['estimated_collection_time_seconds'] = null;
                $candidate['estimated_collection_time_minutes'] = null;
                $candidate['total_estimated_response_minutes'] = null;
                $candidate['_raw_collection_seconds'] = null;
                $candidate['_raw_total_response_seconds'] = null;
                continue;
            }

            $legSeconds = (float) $leg->durationSeconds;
            $totalCollectionSecondsRaw = $legSeconds + $handlingSeconds;
            $totalCollectionSeconds = (int) round($totalCollectionSecondsRaw);

            $candidate['collection_route_status'] = RoadRouteResult::STATUS_AVAILABLE;
            $candidate['volunteer_to_collection_camp_km'] = $leg->distanceKm();
            $candidate['volunteer_to_collection_camp_minutes'] = $leg->travelTimeMinutes();
            $candidate['estimated_collection_time_seconds'] = $totalCollectionSeconds;
            $candidate['estimated_collection_time_minutes'] = round($totalCollectionSecondsRaw / 60, 1);
            $candidate['total_estimated_response_minutes'] = $campToSosSeconds !== null
                ? round(($totalCollectionSecondsRaw + $campToSosSeconds) / 60, 1)
                : null;
            $candidate['_raw_collection_seconds'] = $totalCollectionSecondsRaw;
            $candidate['_raw_total_response_seconds'] = $campToSosSeconds !== null
                ? ($totalCollectionSecondsRaw + $campToSosSeconds)
                : null;
        }
        unset($candidate);

        return $candidates;
    }

    /**
     * @param  array<int, array<string, mixed>>  $candidates
     * @return array<int, array<string, mixed>>
     */
    private function applyNotRequiredEstimates(array $candidates): array
    {
        foreach ($candidates as &$candidate) {
            $candidate['assigned_collection_camp'] = null;
            $candidate['resource_availability_status'] = self::AVAILABILITY_NOT_REQUIRED;
            $candidate['requested_resources_summary'] = [];
            $candidate['collection_handling_minutes'] = 0.0;
            $candidate['collection_route_status'] = self::AVAILABILITY_NOT_REQUIRED;
            $candidate['volunteer_to_collection_camp_km'] = null;
            $candidate['volunteer_to_collection_camp_minutes'] = null;
            $candidate['estimated_collection_time_seconds'] = 0;
            $candidate['estimated_collection_time_minutes'] = 0.0;
            $candidate['total_estimated_response_minutes'] = $candidate['estimated_travel_time_minutes'];
            $candidate['_raw_collection_seconds'] = 0.0;
            $candidate['_raw_total_response_seconds'] = $candidate['_raw_duration_seconds'];
        }
        unset($candidate);

        return $candidates;
    }

    /**
     * @param  array<int, array<string, mixed>>  $candidates
     * @param  array<string, mixed>  $collectionPlan
     * @return array<int, array<string, mixed>>
     */
    private function applyUnavailableEstimates(array $candidates, array $collectionPlan): array
    {
        foreach ($candidates as &$candidate) {
            $candidate['assigned_collection_camp'] = null;
            $candidate['resource_availability_status'] = self::AVAILABILITY_UNAVAILABLE;
            $candidate['requested_resources_summary'] = $collectionPlan['requested_resources'];
            $candidate['collection_handling_minutes'] = null;
            $candidate['collection_route_status'] = self::AVAILABILITY_UNAVAILABLE;
            $candidate['volunteer_to_collection_camp_km'] = null;
            $candidate['volunteer_to_collection_camp_minutes'] = null;
            $candidate['estimated_collection_time_seconds'] = null;
            $candidate['estimated_collection_time_minutes'] = null;
            $candidate['total_estimated_response_minutes'] = null;
            $candidate['_raw_collection_seconds'] = null;
            $candidate['_raw_total_response_seconds'] = null;
        }
        unset($candidate);

        return $candidates;
    }

    /**
     * @param  array<int, array{key: string, label: string, requested_quantity: int}>  $requested
     * @return array<string, mixed>
     */
    private function buildUnavailablePlan(array $requested, int $totalRequestedUnits): array
    {
        $items = array_map(fn (array $req) => [
            'resource' => $req['label'],
            'requested_quantity' => $req['requested_quantity'],
            'available_quantity' => 0,
            'shortage_quantity' => $req['requested_quantity'],
            'matched_inventory_item' => null,
            'unit' => null,
            'status' => self::AVAILABILITY_UNAVAILABLE,
        ], $requested);

        return [
            'resource_availability_status' => self::AVAILABILITY_UNAVAILABLE,
            'has_requested_resources' => true,
            'collection_camp' => null,
            'collection_handling_minutes' => null,
            'requested_resources' => $items,
            'total_requested_units' => $totalRequestedUnits,
            'total_available_units' => 0,
            'total_shortage_units' => $totalRequestedUnits,
            'camp_to_sos_route' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return \Illuminate\Support\Collection<int, Shelter>
     */
    private function loadAuthorizedCandidateCamps(?EmergencyRequest $sos, User $actor, array $options)
    {
        $query = Shelter::query()->where(function ($q) {
            $q->whereNull('status')->orWhere('status', '!=', 'CLOSED');
        });

        if ($actor->isCampAdmin()) {
            $camp = Shelter::find((int) $actor->shelter_id);
            if (! $camp) {
                return collect();
            }

            if ($camp->organization_id !== null) {
                $query->where('organization_id', (int) $camp->organization_id);
            } else {
                $query->where('shelter_id', (int) $camp->shelter_id);
            }
        } elseif ($actor->isOrganization()) {
            $query->where('organization_id', (int) $actor->organization_id);
        } else {
            $scopedOrgId = ! empty($options['organization_id'])
                ? (int) $options['organization_id']
                : ($sos?->organization_id ? (int) $sos->organization_id : null);

            if ($scopedOrgId !== null) {
                $query->where('organization_id', $scopedOrgId);
            }
        }

        return $query->orderBy('shelter_id')->get();
    }

    /**
     * @param  array<int, CampInventory>  $inventories
     * @param  array<int, array{key: string, label: string, requested_quantity: int}>  $requested
     * @return array<string, mixed>
     */
    private function evaluateCampInventory(Shelter $shelter, array $inventories, array $requested): array
    {
        $remainingByInvId = [];
        foreach ($inventories as $inv) {
            $remainingByInvId[$inv->id] = max(0, (int) $inv->quantity);
        }

        $fulfilledCount = 0;
        $partialCount = 0;
        $totalCollectable = 0;
        $totalShortage = 0;
        $itemBreakdown = [];

        foreach ($requested as $req) {
            $needed = $req['requested_quantity'];
            $availableForReq = 0;
            $matchedNames = [];
            $matchedUnit = null;

            foreach ($inventories as $inv) {
                if (($remainingByInvId[$inv->id] ?? 0) <= 0 || ! $inv->resource) {
                    continue;
                }

                if (! $this->matchesResourceItem($req['key'], (string) $inv->resource->item_name, (string) $inv->resource->category)) {
                    continue;
                }

                $take = min($needed - $availableForReq, $remainingByInvId[$inv->id]);
                if ($take <= 0) {
                    continue;
                }

                $availableForReq += $take;
                $remainingByInvId[$inv->id] -= $take;
                $matchedNames[] = $inv->resource->item_name;
                $matchedUnit = $matchedUnit ?? $inv->resource->unit;

                if ($availableForReq >= $needed) {
                    break;
                }
            }

            $shortage = max(0, $needed - $availableForReq);
            $itemStatus = $availableForReq === 0
                ? self::AVAILABILITY_UNAVAILABLE
                : ($shortage === 0 ? self::AVAILABILITY_AVAILABLE : self::AVAILABILITY_INSUFFICIENT);

            if ($itemStatus === self::AVAILABILITY_AVAILABLE) {
                $fulfilledCount++;
            }
            if ($availableForReq > 0) {
                $partialCount++;
            }

            $totalCollectable += $availableForReq;
            $totalShortage += $shortage;

            $itemBreakdown[] = [
                'resource' => $req['label'],
                'requested_quantity' => $needed,
                'available_quantity' => $availableForReq,
                'shortage_quantity' => $shortage,
                'matched_inventory_item' => $matchedNames !== [] ? implode(', ', array_unique($matchedNames)) : null,
                'unit' => $matchedUnit,
                'status' => $itemStatus,
                'camp_shelter_id' => $shelter->shelter_id,
            ];
        }

        return [
            'fulfilled_items_count' => $fulfilledCount,
            'partial_items_count' => $partialCount,
            'total_collectable_units' => $totalCollectable,
            'total_shortage_units' => $totalShortage,
            'items' => $itemBreakdown,
        ];
    }

    private function matchesResourceItem(string $requestedKey, string $itemName, string $category): bool
    {
        $haystack = strtolower(trim($itemName . ' ' . $category));
        if ($haystack === '' || $requestedKey === '') {
            return false;
        }

        if (str_contains($haystack, $requestedKey)) {
            return true;
        }

        foreach (self::RESOURCE_GROUPS as $groupKeywords) {
            $reqInGroup = false;
            foreach ($groupKeywords as $kw) {
                if (str_contains($requestedKey, $kw) || str_contains($kw, $requestedKey)) {
                    $reqInGroup = true;
                    break;
                }
            }

            if (! $reqInGroup) {
                continue;
            }

            foreach ($groupKeywords as $kw) {
                if (str_contains($haystack, $kw)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function calculateHandlingMinutes(int $collectableItemTypes, int $totalCollectableUnits): float
    {
        $base = max(0.5, (float) config('resource_collection.base_prep_minutes', 5.0));
        $perItem = max(0.0, (float) config('resource_collection.per_item_minutes', 2.0));
        $perUnit = max(0.0, (float) config('resource_collection.per_unit_minutes', 0.25));
        $minHandling = max(1.0, (float) config('resource_collection.min_handling_minutes', 3.0));

        $raw = $base + ($collectableItemTypes * $perItem) + ($totalCollectableUnits * $perUnit);

        return round(max($minHandling, $raw), 1);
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
