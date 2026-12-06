<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Restricts browser cross-origin access to explicitly configured frontend
    | origins while allowing native Android, Apple (iOS), and server clients.
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie', 'docs/api*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'https://webapp.wasmer.app,http://localhost:3000,http://127.0.0.1:8000,http://localhost:8000'))
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Origin', 'Content-Type', 'Accept', 'Authorization', 'X-Requested-With', 'X-API-Key', 'Idempotency-Key'],

    'exposed_headers' => ['X-RateLimit-Limit', 'X-RateLimit-Remaining', 'Retry-After'],

    'max_age' => 3600,

    'supports_credentials' => false,

];
