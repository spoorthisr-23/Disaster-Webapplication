<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Configurable Resource Collection Time Estimates
    |--------------------------------------------------------------------------
    |
    | Controls preparation and loading duration estimates at a camp inventory
    | when dispatching a volunteer to pick up SOS requested relief supplies.
    |
    */
    'base_prep_minutes' => max(0.5, (float) env('RESOURCE_COLLECTION_BASE_MINUTES', 5.0)),
    'per_item_minutes' => max(0.0, (float) env('RESOURCE_COLLECTION_PER_ITEM_MINUTES', 2.0)),
    'per_unit_minutes' => max(0.0, (float) env('RESOURCE_COLLECTION_PER_UNIT_MINUTES', 0.25)),
    'min_handling_minutes' => max(1.0, (float) env('RESOURCE_COLLECTION_MIN_MINUTES', 3.0)),

    /*
    |--------------------------------------------------------------------------
    | Quantity & Proximity Defaults
    |--------------------------------------------------------------------------
    */
    'default_units_per_person' => max(1, (int) env('RESOURCE_COLLECTION_UNITS_PER_PERSON', 1)),
    'at_camp_threshold_km' => max(0.05, (float) env('RESOURCE_COLLECTION_AT_CAMP_THRESHOLD_KM', 0.2)),
];
