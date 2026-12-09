<?php

namespace App\Services\Routing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class OsrmRoutingProvider implements RoadRoutingProviderInterface
{
    public function providerName(): string
    {
        return (string) (config('routing.default') ?: 'osrm');
    }

    public function route(mixed $fromLat, mixed $fromLng, mixed $toLat, mixed $toLng): RoadRouteResult
    {
        $batch = $this->routeBatch([
            'single' => [
                'latitude' => $fromLat,
                'longitude' => $fromLng,
            ],
        ], $toLat, $toLng);

        return $batch['single'];
    }

    /**
     * @param  array<int|string, array{latitude: mixed, longitude: mixed}>  $origins
     * @return array<int|string, RoadRouteResult>
     */
    public function routeBatch(array $origins, mixed $toLat, mixed $toLng): array
    {
        $settings = $this->resolveSettings();
        $provider = $settings['provider'];

        if ($origins === []) {
            return [];
        }

        if (! $this->hasValidCoords($toLat, $toLng)) {
            $results = [];
            foreach ($origins as $key => $_) {
                $results[$key] = RoadRouteResult::unavailable($provider, 'invalid_coordinates');
            }

            return $results;
        }

        $destLat = (float) $toLat;
        $destLng = (float) $toLng;
        $results = [];
        $pending = [];

        foreach ($origins as $key => $origin) {
            $fromLat = $origin['latitude'] ?? null;
            $fromLng = $origin['longitude'] ?? null;

            if (! $this->hasValidCoords($fromLat, $fromLng)) {
                $results[$key] = RoadRouteResult::unavailable($provider, 'invalid_coordinates');
                continue;
            }

            $origLat = (float) $fromLat;
            $origLng = (float) $fromLng;
            $cacheKey = $this->buildCacheKey($settings, $origLat, $origLng, $destLat, $destLng);

            if ($settings['cache_ttl'] > 0) {
                $cached = Cache::get($cacheKey);
                if (is_array($cached) && isset($cached['distance'], $cached['duration'])) {
                    $results[$key] = RoadRouteResult::available(
                        $provider,
                        (float) $cached['distance'],
                        (float) $cached['duration']
                    );
                    continue;
                }
            }

            $pending[$key] = [
                'url' => $this->buildRouteUrl($settings, $origLat, $origLng, $destLat, $destLng),
                'cache_key' => $cacheKey,
            ];
        }

        if ($pending === []) {
            return $results;
        }

        $responses = Http::pool(function (Pool $pool) use ($pending, $settings) {
            $calls = [];
            foreach ($pending as $key => $item) {
                $client = $pool->as((string) $key)
                    ->acceptJson()
                    ->timeout($settings['timeout'])
                    ->withHeaders($this->buildHeaders($settings));

                $calls[] = $client->get($item['url']);
            }

            return $calls;
        });

        foreach ($pending as $key => $item) {
            $response = $responses[(string) $key] ?? null;
            $parsed = $this->parseResponse($response, $provider);

            if ($parsed->isAvailable() && $settings['cache_ttl'] > 0) {
                Cache::put($item['cache_key'], [
                    'distance' => $parsed->distanceMeters,
                    'duration' => $parsed->durationSeconds,
                ], now()->addSeconds($settings['cache_ttl']));
            }

            $results[$key] = $parsed;
        }

        return $results;
    }

    /**
     * @return array{provider: string, base_url: string, profile: string, timeout: int, cache_ttl: int, api_key: ?string, user_agent: string}
     */
    private function resolveSettings(): array
    {
        $providerKey = (string) (config('routing.default') ?: 'osrm');
        $cfg = config("routing.providers.{$providerKey}", config('routing.providers.osrm', []));

        return [
            'provider' => $providerKey,
            'base_url' => rtrim((string) ($cfg['base_url'] ?? 'https://router.project-osrm.org'), '/'),
            'profile' => trim((string) ($cfg['profile'] ?? 'driving')) ?: 'driving',
            'timeout' => max(1, (int) ($cfg['timeout_seconds'] ?? 5)),
            'cache_ttl' => max(0, (int) config('routing.cache_ttl_seconds', 60)),
            'api_key' => isset($cfg['api_key']) && $cfg['api_key'] !== '' ? (string) $cfg['api_key'] : null,
            'user_agent' => (string) ($cfg['user_agent'] ?? 'DisasterReliefCommand/1.0'),
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, string>
     */
    private function buildHeaders(array $settings): array
    {
        $headers = [
            'User-Agent' => $settings['user_agent'],
        ];

        if (! empty($settings['api_key'])) {
            $headers['Authorization'] = 'Bearer ' . $settings['api_key'];
        }

        return $headers;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function buildRouteUrl(array $settings, float $fromLat, float $fromLng, float $toLat, float $toLng): string
    {
        // OSRM route syntax strictly uses longitude,latitude pairs
        $coordinates = sprintf('%.6F,%.6F;%.6F,%.6F', $fromLng, $fromLat, $toLng, $toLat);

        return sprintf(
            '%s/route/v1/%s/%s?overview=false',
            $settings['base_url'],
            rawurlencode($settings['profile']),
            $coordinates
        );
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function buildCacheKey(array $settings, float $fromLat, float $fromLng, float $toLat, float $toLng): string
    {
        return sprintf(
            'road_route:%s:%s:%.5f,%.5f:%.5f,%.5f',
            $settings['provider'],
            $settings['profile'],
            $fromLat,
            $fromLng,
            $toLat,
            $toLng
        );
    }

    private function parseResponse(mixed $response, string $provider): RoadRouteResult
    {
        if ($response instanceof ConnectionException) {
            return RoadRouteResult::unavailable($provider, 'timeout');
        }

        if ($response instanceof \Throwable) {
            $msg = strtolower($response->getMessage());
            $reason = str_contains($msg, 'timed out') || str_contains($msg, 'timeout')
                ? 'timeout'
                : 'provider_unavailable';

            return RoadRouteResult::unavailable($provider, $reason);
        }

        if (! $response instanceof Response) {
            return RoadRouteResult::unavailable($provider, 'provider_unavailable');
        }

        if (! $response->successful()) {
            $payload = $response->json();
            if (is_array($payload) && ($payload['code'] ?? null) === 'NoRoute') {
                return RoadRouteResult::unavailable($provider, 'no_route');
            }

            return RoadRouteResult::unavailable($provider, 'provider_unavailable');
        }

        $json = $response->json();
        if (! is_array($json)) {
            return RoadRouteResult::unavailable($provider, 'invalid_response');
        }

        $code = $json['code'] ?? null;
        if ($code !== 'Ok') {
            $reason = in_array($code, ['NoRoute', 'NoSegment'], true) ? 'no_route' : 'invalid_response';

            return RoadRouteResult::unavailable($provider, $reason);
        }

        $route = $json['routes'][0] ?? null;
        if (! is_array($route) || ! array_key_exists('distance', $route) || ! array_key_exists('duration', $route)) {
            return RoadRouteResult::unavailable($provider, 'no_route');
        }

        $distance = $route['distance'];
        $duration = $route['duration'];
        if (! is_numeric($distance) || ! is_numeric($duration) || ! is_finite((float) $distance) || ! is_finite((float) $duration)) {
            return RoadRouteResult::unavailable($provider, 'invalid_response');
        }

        if ((float) $distance < 0 || (float) $duration < 0) {
            return RoadRouteResult::unavailable($provider, 'invalid_response');
        }

        return RoadRouteResult::available($provider, (float) $distance, (float) $duration);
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
