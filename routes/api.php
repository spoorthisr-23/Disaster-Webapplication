<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DisasterEventController;
use App\Http\Controllers\DistributionController;
use App\Http\Controllers\EmergencyRequestController;
use App\Http\Controllers\IncidentReportController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\ReliefRequestController;
use App\Http\Controllers\ResourceController;
use App\Http\Controllers\ShelterController;
use App\Http\Controllers\VolunteerController;
use Illuminate\Support\Facades\Route;

// ==============================================================================
// 1. AUTHENTICATION (ADMIN & ORGANIZATIONS)
// ==============================================================================
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Organization Dashboard & Scoped Operations
Route::get('/organization/dashboard', [OrganizationController::class, 'dashboard']);

Route::post('/organization/volunteers/{id}/assign', [OrganizationController::class, 'assignVolunteer'])
    ->middleware('permission:approve_volunteers');

Route::post('/organization/resources', [OrganizationController::class, 'storeResource'])
    ->middleware('permission:manage_resources');

Route::put('/organization/resources/{id}', [OrganizationController::class, 'updateResource'])
    ->middleware('permission:manage_resources');

Route::put('/organization/shelters/{id}/occupancy', [OrganizationController::class, 'updateShelterOccupancy'])
    ->middleware('permission:manage_shelters');

Route::post('/organization/distributions', [OrganizationController::class, 'storeDistribution'])
    ->middleware('permission:manage_relief_activities');   
    // Scoped queries for logged-in organization
    Route::get('/my-shelters', [OrganizationController::class, 'myShelters']);
    Route::get('/my-resources', [OrganizationController::class, 'myResources']);
});

// ==============================================================================
// 2. ORGANIZATIONS (NGOS, HOSPITALS, DISASTER RESPONSE TEAMS)
// ==============================================================================
Route::get('/organizations', [OrganizationController::class, 'index']);
Route::get('/organizations/{id}', [OrganizationController::class, 'show']);
Route::post('/organizations', [OrganizationController::class, 'store'])
    ->middleware(['auth:sanctum', 'permission:manage_organizations']);

Route::put('/organizations/{id}', [OrganizationController::class, 'update'])
    ->middleware(['auth:sanctum', 'permission:manage_organizations']);
// ==============================================================================
// 3. EMERGENCY REQUESTS & CITIZEN TRACKING
// ==============================================================================

// 3. EMERGENCY REQUESTS & CITIZEN TRACKING
Route::get('/emergency-requests', [EmergencyRequestController::class, 'index'])
    ->middleware(['auth:sanctum', 'permission:view_requests']);
Route::get('/emergency-requests/track/{code}', [EmergencyRequestController::class, 'trackByCode']);
Route::get('/emergency-requests/{id}', [EmergencyRequestController::class, 'show'])
    ->middleware(['auth:sanctum', 'permission:view_requests']);

Route::post('/emergency-requests', [EmergencyRequestController::class, 'store']);

Route::put('/emergency-requests/{id}', [EmergencyRequestController::class, 'update'])
    ->middleware(['auth:sanctum', 'permission:update_request_status']);


// ==============================================================================
// 4. DISASTER EVENTS
// ==============================================================================
Route::get('/disaster-events', [DisasterEventController::class, 'index']);
Route::get('/disaster-events/{id}', [DisasterEventController::class, 'show']);
Route::post('/disaster-events', [DisasterEventController::class, 'store'])
    ->middleware(['auth:sanctum', 'permission:manage_disaster_events']);

Route::put('/disaster-events/{id}', [DisasterEventController::class, 'update'])
    ->middleware(['auth:sanctum', 'permission:manage_disaster_events']);

Route::delete('/disaster-events/{id}', [DisasterEventController::class, 'destroy'])
    ->middleware(['auth:sanctum', 'permission:manage_disaster_events']);
Route::view('/disaster-test', 'disaster-test');

// ==============================================================================
// 5. INCIDENT REPORTS
// ==============================================================================
Route::get('/incident-reports', [IncidentReportController::class, 'index']);
Route::get('/incident-reports/{id}', [IncidentReportController::class, 'show']);
Route::post('/incident-reports', [IncidentReportController::class, 'store']);

// ==============================================================================
// 6. WAREHOUSE RESOURCES
// ==============================================================================
Route::get('/resources', [ResourceController::class, 'index']);
Route::get('/resources/{id}', [ResourceController::class, 'show']);
Route::post('/resources', [ResourceController::class, 'store'])
    ->middleware(['auth:sanctum', 'permission:manage_resources']);
Route::put('/resources/{id}', [ResourceController::class, 'update'])
    ->middleware(['auth:sanctum', 'permission:manage_resources']);

// ==============================================================================
// 7. AID DISTRIBUTIONS
// ==============================================================================
Route::get('/distributions', [DistributionController::class, 'index']);
Route::get('/distributions/{id}', [DistributionController::class, 'show']);
Route::post('/distributions', [DistributionController::class, 'store'])
    ->middleware(['auth:sanctum', 'permission:manage_relief_activities']);

// ==============================================================================
// 8. SHELTERS
// ==============================================================================
Route::get('/shelters', [ShelterController::class, 'index']);
Route::get('/shelters/{id}', [ShelterController::class, 'show']);
Route::post('/shelters', [ShelterController::class, 'store'])
    ->middleware(['auth:sanctum', 'permission:manage_shelters']);
Route::put('/shelters/{id}', [ShelterController::class, 'update'])
    ->middleware(['auth:sanctum', 'permission:manage_shelters']);

// ==============================================================================
// 9. VOLUNTEERS
// ==============================================================================
Route::get('/volunteers', [VolunteerController::class, 'index']);
Route::get('/volunteers/{id}', [VolunteerController::class, 'show']);
Route::post('/volunteers', [VolunteerController::class, 'store']);
Route::put('/volunteers/{id}', [VolunteerController::class, 'update'])
    ->middleware(['auth:sanctum', 'permission:approve_volunteers']);

// ==============================================================================
// 10. RELIEF REQUESTS
// ==============================================================================

// 10. RELIEF REQUESTS

Route::get('/relief-requests', [ReliefRequestController::class, 'index'])
    ->middleware('auth:sanctum');

Route::get('/relief-requests/{id}', [ReliefRequestController::class, 'show'])
    ->middleware('auth:sanctum');

// Public submission for citizens
Route::post('/relief-requests', [ReliefRequestController::class, 'store']);

// Only authorized users can update request status
Route::put('/relief-requests/{id}', [ReliefRequestController::class, 'update'])
    ->middleware(['auth:sanctum', 'permission:update_request_status']);

