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
    Route::get('/organization/camps/{id}', [OrganizationController::class, 'campDetail']);
    Route::get('/organization/volunteers/{id}', [OrganizationController::class, 'volunteerDetail']);
    Route::post('/organization/volunteers/{id}/assign', [OrganizationController::class, 'assignVolunteer']);
    Route::post('/organization/resources', [OrganizationController::class, 'storeResource']);
    Route::put('/organization/resources/{id}', [OrganizationController::class, 'updateResource']);
    Route::put('/organization/shelters/{id}/occupancy', [OrganizationController::class, 'updateShelterOccupancy']);
    Route::post('/organization/shelter-requests', [OrganizationController::class, 'storeShelterRequest']);
    Route::post('/organization/distributions', [OrganizationController::class, 'storeDistribution']);

    // Strict Organization Admin operational camp, camp-admin, and supply-request management
    Route::middleware('organization')->prefix('organization')->group(function () {
        Route::get('/camps', [OrganizationController::class, 'camps']);
        Route::post('/camps', [OrganizationController::class, 'storeCamp'])
            ->middleware('limit.json:64');
        Route::put('/camps/{id}', [OrganizationController::class, 'updateCamp'])
            ->middleware('limit.json:64');

        Route::get('/camp-admins', [OrganizationController::class, 'campAdmins']);
        Route::post('/camp-admins', [OrganizationController::class, 'storeCampAdmin'])
            ->middleware('limit.json:64');
        Route::patch('/camp-admins/{id}/camp', [OrganizationController::class, 'assignCampAdminShelter'])
            ->middleware('limit.json:64');
        Route::patch('/camp-admins/{id}/status', [OrganizationController::class, 'updateCampAdminStatus'])
            ->middleware('limit.json:64');

        Route::get('/supply-requests', [OrganizationController::class, 'supplyRequests']);
        Route::get('/supply-requests/{id}', [OrganizationController::class, 'showSupplyRequest']);
        Route::post('/supply-requests/{id}/approve', [OrganizationController::class, 'approveSupplyRequest'])
            ->middleware('limit.json:64');
        Route::post('/supply-requests/{id}/reject', [OrganizationController::class, 'rejectSupplyRequest'])
            ->middleware('limit.json:64');
        Route::post('/supply-requests/{id}/fulfill', [OrganizationController::class, 'fulfillSupplyRequest']);

        Route::get('/sos-requests', [OrganizationController::class, 'sosRequests']);
        Route::get('/sos-requests/{id}/nearby-volunteers', [OrganizationController::class, 'nearbyVolunteersForSos']);
        Route::post('/sos-requests/{id}/assign-volunteer', [OrganizationController::class, 'assignVolunteerToSos'])
            ->middleware('limit.json:64');
        Route::get('/simulation/bengaluru', [OrganizationController::class, 'bengaluruSimulation']);

        Route::post('/volunteers', [OrganizationController::class, 'storeVolunteer'])
            ->middleware('limit.json:64');
        Route::patch('/volunteers/{id}/camp', [OrganizationController::class, 'assignVolunteerCamp'])
            ->middleware('limit.json:64');
        Route::get('/reports', [OrganizationController::class, 'reports']);
        Route::get('/profile', [OrganizationController::class, 'profile']);
        Route::put('/profile', [OrganizationController::class, 'updateProfile'])
            ->middleware('limit.json:64');
    });

    // Scoped queries for logged-in organization
    Route::get('/my-shelters', [OrganizationController::class, 'myShelters']);
    Route::get('/my-resources', [OrganizationController::class, 'myResources']);
});

// ==============================================================================
// 2. ORGANIZATIONS (NGOS, HOSPITALS, DISASTER RESPONSE TEAMS)
// ==============================================================================
Route::get('/organizations', [OrganizationController::class, 'index']);
Route::get('/organizations/{id}', [OrganizationController::class, 'show']);
Route::post('/organizations', [OrganizationController::class, 'store']);
Route::put('/organizations/{id}', [OrganizationController::class, 'update']);

// ==============================================================================
// 3. EMERGENCY REQUESTS & CITIZEN TRACKING
// ==============================================================================
Route::get('/emergency-requests', [EmergencyRequestController::class, 'index']);
Route::get('/emergency-requests/track/{code}', [EmergencyRequestController::class, 'trackByCode']);
Route::get('/emergency-requests/{id}', [EmergencyRequestController::class, 'show']);
Route::post('/emergency-requests', [EmergencyRequestController::class, 'store']);
Route::put('/emergency-requests/{id}', [EmergencyRequestController::class, 'update']);

// ==============================================================================
// 4. DISASTER EVENTS
// ==============================================================================
Route::get('/disaster-events', [DisasterEventController::class, 'index']);
Route::get('/disaster-events/{id}', [DisasterEventController::class, 'show']);
Route::post('/disaster-events', [DisasterEventController::class, 'store']);
Route::put('/disaster-events/{id}', [DisasterEventController::class, 'update']);
Route::delete('/disaster-events/{id}', [DisasterEventController::class, 'destroy']);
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
Route::post('/resources', [ResourceController::class, 'store']);
Route::put('/resources/{id}', [ResourceController::class, 'update']);

// ==============================================================================
// 7. AID DISTRIBUTIONS
// ==============================================================================
Route::get('/distributions', [DistributionController::class, 'index']);
Route::get('/distributions/{id}', [DistributionController::class, 'show']);
Route::post('/distributions', [DistributionController::class, 'store']);

// ==============================================================================
// 8. SHELTERS
// ==============================================================================
Route::get('/shelters', [ShelterController::class, 'index']);
Route::get('/shelters/{id}', [ShelterController::class, 'show']);
Route::post('/shelters', [ShelterController::class, 'store']);
Route::put('/shelters/{id}', [ShelterController::class, 'update']);

// ==============================================================================
// 9. VOLUNTEERS
// ==============================================================================
Route::get('/volunteers', [VolunteerController::class, 'index']);
Route::get('/volunteers/{id}', [VolunteerController::class, 'show']);
Route::post('/volunteers', [VolunteerController::class, 'store']);
Route::put('/volunteers/{id}', [VolunteerController::class, 'update']);

// ==============================================================================
// 10. RELIEF REQUESTS
// ==============================================================================
Route::get('/relief-requests', [ReliefRequestController::class, 'index']);
Route::get('/relief-requests/{id}', [ReliefRequestController::class, 'show']);
Route::post('/relief-requests', [ReliefRequestController::class, 'store']);
Route::put('/relief-requests/{id}', [ReliefRequestController::class, 'update']);

// ==============================================================================
// 11. ANDROID VOLUNTEER AUTHENTICATION & SELF-SERVICE
// ==============================================================================
Route::prefix('volunteer')->group(function () {
    Route::post('/register', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'register'])
        ->middleware(['limit.json:64', 'throttle:volunteer-auth']);
    Route::post('/login', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'login'])
        ->middleware(['limit.json:64', 'throttle:volunteer-auth']);
    Route::post('/forgot-password', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'forgotPassword'])
        ->middleware(['limit.json:64', 'throttle:volunteer-password-reset']);
    Route::post('/reset-password', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'resetPassword'])
        ->middleware(['limit.json:64', 'throttle:volunteer-auth']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'logout']);
        Route::get('/profile', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'profile']);
        Route::put('/profile', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'updateProfile'])
            ->middleware('limit.json:64');
        Route::patch('/availability', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'updateAvailability'])
            ->middleware('limit.json:64');
        Route::patch('/location', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'updateLocation'])
            ->middleware('limit.json:64');
        Route::get('/assignments', [\App\Http\Controllers\Api\VolunteerAssignmentController::class, 'myAssignments']);
        Route::post('/assignments/{id}/start-duty', [\App\Http\Controllers\Api\VolunteerAssignmentController::class, 'startEmergencyDuty']);
        Route::get('/notifications', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'notifications']);
        Route::post('/notifications/read-all', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'markAllNotificationsRead']);
        Route::post('/notifications/{notificationId}/read', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'markNotificationRead']);
        Route::get('/camps', [\App\Http\Controllers\Api\VolunteerAssignmentController::class, 'myCamps']);
        Route::post('/reports', [\App\Http\Controllers\Api\VolunteerAssignmentController::class, 'storeReport'])
            ->middleware('limit.json:64');
        Route::get('/dashboard', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'dashboard']);
        Route::get('/pin', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'pinStatus']);
        Route::post('/pin/regenerate', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'regeneratePin']);
        Route::get('/attendance', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'attendance']);
        Route::post('/attendance/start-duty', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'startDuty']);
        Route::post('/attendance/check-out', [\App\Http\Controllers\Api\VolunteerAuthController::class, 'checkOut']);
    });
});

// ==============================================================================
// 12. ANDROID PUBLIC ANONYMOUS SOS & OFFLINE P2P SYNC
// ==============================================================================
Route::post('/emergency-alerts', [\App\Http\Controllers\Api\EmergencyAlertController::class, 'store'])
    ->middleware(['limit.json:64', 'throttle:public-sos']);
Route::get('/emergency-alerts/track/{trackingCode}', [\App\Http\Controllers\Api\EmergencyAlertController::class, 'track'])
    ->middleware('throttle:public-read');
Route::post('/offline-alerts/sync', [\App\Http\Controllers\Api\OfflineAlertSyncController::class, 'sync'])
    ->middleware(['limit.json:512', 'throttle:offline-sync']);

// ==============================================================================
// 13. ANDROID DISASTER EVENTS, NEARBY SHELTERS & ASSIGNMENTS (STANDARD ENVELOPE)
// ==============================================================================
Route::prefix('assignments')->middleware('auth:sanctum')->group(function () {
    Route::post('/', [\App\Http\Controllers\Api\VolunteerAssignmentController::class, 'store'])
        ->middleware('limit.json:64');
    Route::patch('/{id}/accept', [\App\Http\Controllers\Api\VolunteerAssignmentController::class, 'accept']);
    Route::patch('/{id}/reject', [\App\Http\Controllers\Api\VolunteerAssignmentController::class, 'reject'])
        ->middleware('limit.json:64');
    Route::patch('/{id}/status', [\App\Http\Controllers\Api\VolunteerAssignmentController::class, 'updateStatus'])
        ->middleware('limit.json:64');
});

Route::prefix('v1')->group(function () {
    Route::post('/sos-requests', [\App\Http\Controllers\Api\EmergencyAlertController::class, 'storeV1'])
        ->middleware(['limit.json:64', 'throttle:public-sos']);
    Route::get('/sos-requests/{trackingCode}', [\App\Http\Controllers\Api\EmergencyAlertController::class, 'track'])
        ->middleware('throttle:public-read');
    Route::post('/sos-requests/{trackingCode}/cancel', [\App\Http\Controllers\Api\EmergencyAlertController::class, 'cancelPublic'])
        ->middleware(['limit.json:64', 'throttle:public-sos']);

    Route::get('/disaster-events', [\App\Http\Controllers\Api\V1\DisasterEventV1Controller::class, 'index'])
        ->middleware('throttle:public-read');
    Route::get('/disaster-events/{id}', [\App\Http\Controllers\Api\V1\DisasterEventV1Controller::class, 'show'])
        ->middleware('throttle:public-read');

    Route::get('/shelters/nearby', [\App\Http\Controllers\Api\V1\ShelterV1Controller::class, 'nearby'])
        ->middleware('throttle:public-read');
    Route::get('/shelters', [\App\Http\Controllers\Api\V1\ShelterV1Controller::class, 'index'])
        ->middleware('throttle:public-read');
    Route::get('/shelters/{id}', [\App\Http\Controllers\Api\V1\ShelterV1Controller::class, 'show'])
        ->middleware('throttle:public-read');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/volunteers/nearby', [\App\Http\Controllers\Api\V1\NearbyVolunteerV1Controller::class, 'index']);
        Route::get('/emergency-alerts/{id}/nearby-volunteers', [\App\Http\Controllers\Api\V1\NearbyVolunteerV1Controller::class, 'forAlert']);
        Route::get('/emergency-alerts', [\App\Http\Controllers\Api\EmergencyAlertController::class, 'index']);
        Route::get('/emergency-alerts/{id}', [\App\Http\Controllers\Api\EmergencyAlertController::class, 'show']);
        Route::patch('/emergency-alerts/{id}/status', [\App\Http\Controllers\Api\EmergencyAlertController::class, 'updateStatus'])
            ->middleware('limit.json:64');

        Route::post('/disaster-events', [\App\Http\Controllers\Api\V1\DisasterEventV1Controller::class, 'store'])
            ->middleware('limit.json:64');
        Route::patch('/disaster-events/{id}', [\App\Http\Controllers\Api\V1\DisasterEventV1Controller::class, 'update'])
            ->middleware('limit.json:64');

        Route::post('/shelters', [\App\Http\Controllers\Api\V1\ShelterV1Controller::class, 'store'])
            ->middleware('limit.json:64');
        Route::patch('/shelters/{id}/occupancy', [\App\Http\Controllers\Api\V1\ShelterV1Controller::class, 'updateOccupancy'])
            ->middleware('limit.json:64');
    });
});

// ==============================================================================
// 14. ADMIN COMMAND CENTER (SYSTEM-WIDE MONITORING & COORDINATION)
// ==============================================================================
Route::prefix('admin')->middleware(['auth:sanctum', 'admin'])->group(function () {
    Route::get('/overview', [\App\Http\Controllers\AdminController::class, 'overview']);

    Route::get('/organizations', [\App\Http\Controllers\AdminController::class, 'organizations']);
    Route::post('/organizations', [\App\Http\Controllers\AdminController::class, 'storeOrganization'])->middleware('limit.json:64');
    Route::get('/organizations/{id}', [\App\Http\Controllers\AdminController::class, 'showOrganization']);
    Route::patch('/organizations/{id}/status', [\App\Http\Controllers\AdminController::class, 'updateOrganizationStatus']);

    Route::get('/users', [\App\Http\Controllers\AdminController::class, 'users']);
    Route::post('/users', [\App\Http\Controllers\AdminController::class, 'storeUser']);
    Route::patch('/users/{id}/status', [\App\Http\Controllers\AdminController::class, 'updateUserStatus']);
    Route::patch('/users/{id}/role', [\App\Http\Controllers\AdminController::class, 'updateUserRole']);

    Route::get('/disasters', [\App\Http\Controllers\AdminController::class, 'disasters']);
    Route::post('/disasters', [\App\Http\Controllers\AdminController::class, 'storeDisaster']);
    Route::put('/disasters/{id}', [\App\Http\Controllers\AdminController::class, 'updateDisaster']);

    Route::get('/sos-requests', [\App\Http\Controllers\AdminController::class, 'sosRequests']);
    Route::get('/sos-requests/{id}/nearby-volunteers', [\App\Http\Controllers\AdminController::class, 'nearbyVolunteersForSos']);
    Route::get('/sos-requests/{id}', [\App\Http\Controllers\AdminController::class, 'showSosRequest']);
    Route::patch('/sos-requests/{id}', [\App\Http\Controllers\AdminController::class, 'updateSosRequest']);

    Route::get('/rescue-coordination', [\App\Http\Controllers\AdminController::class, 'rescueCoordination']);
    Route::post('/rescue-coordination/assign', [\App\Http\Controllers\AdminController::class, 'assignRescueVolunteer']);

    Route::get('/camps', [\App\Http\Controllers\AdminController::class, 'camps']);
    Route::post('/camps', [\App\Http\Controllers\AdminController::class, 'storeCamp'])->middleware('limit.json:64');
    Route::put('/camps/{id}', [\App\Http\Controllers\AdminController::class, 'updateCamp'])->middleware('limit.json:64');
    Route::patch('/camps/{id}/organization', [\App\Http\Controllers\AdminController::class, 'assignCampOrganization']);
    Route::get('/volunteers', [\App\Http\Controllers\AdminController::class, 'volunteers']);
    Route::get('/resources', [\App\Http\Controllers\AdminController::class, 'resources']);
    Route::get('/reports', [\App\Http\Controllers\AdminController::class, 'reports']);
    Route::get('/activity-logs', [\App\Http\Controllers\AdminController::class, 'activityLogs']);
    Route::get('/simulation/bengaluru', [\App\Http\Controllers\AdminController::class, 'bengaluruSimulation']);
});

// ==============================================================================
// 15. CAMP ADMIN PORTAL (SCOPED STRICTLY TO ASSIGNED SHELTER / RELIEF CAMP)
// ==============================================================================
Route::prefix('camp-admin')->middleware(['auth:sanctum', 'camp_admin'])->group(function () {
    Route::get('/overview', [\App\Http\Controllers\CampAdminController::class, 'overview']);
    Route::get('/camp', [\App\Http\Controllers\CampAdminController::class, 'campInfo']);
    Route::put('/camp', [\App\Http\Controllers\CampAdminController::class, 'updateCampInfo']);

    Route::get('/occupancy', [\App\Http\Controllers\CampAdminController::class, 'occupancy']);
    Route::put('/occupancy', [\App\Http\Controllers\CampAdminController::class, 'updateOccupancy']);
    Route::post('/occupancy/request-capacity', [\App\Http\Controllers\CampAdminController::class, 'requestCapacity']);

    Route::get('/volunteers', [\App\Http\Controllers\CampAdminController::class, 'volunteers']);
    Route::get('/volunteers/{id}', [\App\Http\Controllers\CampAdminController::class, 'showVolunteer']);
    Route::post('/volunteers/{id}/tasks', [\App\Http\Controllers\CampAdminController::class, 'storeTask']);
    Route::get('/assignments', [\App\Http\Controllers\CampAdminController::class, 'assignments']);

    Route::post('/verify', [\App\Http\Controllers\CampAdminController::class, 'verifyIdentity'])
        ->middleware('throttle:camp-verify');

    Route::get('/attendance', [\App\Http\Controllers\CampAdminController::class, 'attendanceIndex']);
    Route::post('/attendance/check-in', [\App\Http\Controllers\CampAdminController::class, 'checkIn']);
    Route::post('/attendance/{id}/start-duty', [\App\Http\Controllers\CampAdminController::class, 'startDuty']);
    Route::post('/attendance/{id}/check-out', [\App\Http\Controllers\CampAdminController::class, 'checkOut']);

    Route::get('/resources', [\App\Http\Controllers\CampAdminController::class, 'resources']);
    Route::get('/supply-requests', [\App\Http\Controllers\CampAdminController::class, 'supplyRequests']);
    Route::post('/supply-requests', [\App\Http\Controllers\CampAdminController::class, 'storeSupplyRequest']);

    Route::get('/sos-requests', [\App\Http\Controllers\CampAdminController::class, 'sosMonitoring']);
    Route::get('/sos-requests/{id}/nearby-volunteers', [\App\Http\Controllers\CampAdminController::class, 'nearbyVolunteersForSos']);
    Route::post('/sos-requests/{id}/assign-volunteer', [\App\Http\Controllers\CampAdminController::class, 'assignVolunteerToSos']);
    Route::patch('/sos-requests/{id}/status', [\App\Http\Controllers\CampAdminController::class, 'updateSosStatus']);
    Route::get('/notifications', [\App\Http\Controllers\CampAdminController::class, 'notifications']);
    Route::post('/notifications/read-all', [\App\Http\Controllers\CampAdminController::class, 'markAllNotificationsRead']);
    Route::post('/notifications/{notificationId}/read', [\App\Http\Controllers\CampAdminController::class, 'markNotificationRead']);
    Route::get('/map', [\App\Http\Controllers\CampAdminController::class, 'mapData']);
    Route::post('/recommendations', [\App\Http\Controllers\CampAdminController::class, 'recommendSos']);
    Route::get('/activities', [\App\Http\Controllers\CampAdminController::class, 'activities']);
    Route::get('/simulation/bengaluru', [\App\Http\Controllers\CampAdminController::class, 'bengaluruSimulation']);
});
