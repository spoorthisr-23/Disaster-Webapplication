<?php

return [
    'volunteer_location_freshness_minutes' => max(1, (int) env('VOLUNTEER_LOCATION_FRESHNESS_MINUTES', 30)),
    'nearby_volunteer_default_radius_km' => (float) env('NEARBY_VOLUNTEER_DEFAULT_RADIUS_KM', 50.0),
    'nearby_volunteer_max_radius_km' => (float) env('NEARBY_VOLUNTEER_MAX_RADIUS_KM', 500.0),
    'nearby_volunteer_default_limit' => max(1, (int) env('NEARBY_VOLUNTEER_DEFAULT_LIMIT', 25)),
];
