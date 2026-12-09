<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default Road Routing Provider
    |--------------------------------------------------------------------------
    |
    | Controls which routing provider resolves RoadRoutingProviderInterface.
    | Supported drivers: "osrm" (extendable via providers map & container).
    |
    */
    'default' => env('ROUTING_PROVIDER', 'osrm'),

    /*
    |--------------------------------------------------------------------------
    | Route Caching & Batch Limits
    |--------------------------------------------------------------------------
    */
    'cache_ttl_seconds' => max(0, (int) env('ROUTING_CACHE_TTL_SECONDS', 60)),
    'max_candidates' => max(1, min(100, (int) env('ROUTING_MAX_CANDIDATES', 25))),

    /*
    |--------------------------------------------------------------------------
    | Provider Configurations
    |--------------------------------------------------------------------------
    */
    'providers' => [
        'osrm' => [
            'driver' => 'osrm',
            'base_url' => rtrim((string) env('ROUTING_OSRM_BASE_URL', 'https://router.project-osrm.org'), '/'),
            'profile' => trim((string) env('ROUTING_OSRM_PROFILE', 'driving')) ?: 'driving',
            'timeout_seconds' => max(1, (int) env('ROUTING_TIMEOUT_SECONDS', 5)),
            'api_key' => env('ROUTING_API_KEY'),
            'user_agent' => env('ROUTING_USER_AGENT', 'DisasterReliefCommand/1.0'),
        ],
    ],
];
