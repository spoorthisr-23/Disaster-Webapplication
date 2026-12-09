<?php

namespace App\Services\Routing;

interface RoadRoutingProviderInterface
{
    /**
     * Configured identifier of the active routing provider (e.g. "osrm").
     */
    public function providerName(): string;

    /**
     * Calculate road distance and duration from origin coordinates to destination coordinates.
     */
    public function route(mixed $fromLat, mixed $fromLng, mixed $toLat, mixed $toLng): RoadRouteResult;

    /**
     * Calculate road routes concurrently for multiple origin coordinate pairs to one destination.
     *
     * @param  array<int|string, array{latitude: mixed, longitude: mixed}>  $origins
     * @return array<int|string, RoadRouteResult>
     */
    public function routeBatch(array $origins, mixed $toLat, mixed $toLng): array;
}
