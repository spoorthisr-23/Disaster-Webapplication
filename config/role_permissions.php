
<?php

return [

    'admin' => [
        'manage_users',
        'approve_volunteers',
        'view_requests',
        'update_request_status',
        'manage_shelters',
        'manage_resources',
        'manage_relief_activities',
        'view_assigned_tasks',
        'update_task_progress',
        'create_request',
        'view_own_requests',
        'manage_organizations',
        'manage_disaster_events',
    ],

    'government' => [
        'view_requests',
        'update_request_status',
        'manage_shelters',
        'manage_resources',
        'manage_disaster_events',
    ],

    'ngo' => [
        'view_requests',
        'manage_resources',
        'manage_relief_activities',
        'approve_volunteers',
    ],

    'hospital' => [
        'view_relevant_requests',
        'update_medical_status',
    ],

    'volunteer' => [
        'view_assigned_tasks',
        'update_task_progress',
    ],

    'affected_person' => [
        'create_request',
        'view_own_requests',
    ],

];
