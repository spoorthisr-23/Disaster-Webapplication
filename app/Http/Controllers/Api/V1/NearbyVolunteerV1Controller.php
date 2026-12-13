<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Management\NearbyVolunteersRequest;
use App\Models\EmergencyRequest;
use App\Models\User;
use App\Services\NearbyVolunteerService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * @tags Volunteers
 */
class NearbyVolunteerV1Controller extends Controller
{
    use ApiResponse;

    public function __construct(private readonly NearbyVolunteerService $nearbyService)
    {
    }

    /**
     * Identify eligible nearby volunteers by SOS request ID or explicit GPS coordinates.
     */
    public function index(NearbyVolunteersRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->isAdmin() && ! $user->isOrganization() && ! $user->isCampAdmin())) {
            return $this->errorResponse('Authorized coordinator role (admin, organization, or camp_admin) required.', 403);
        }

        $validated = $request->validated();
        $options = $request->nearbyOptions();

        if (! empty($validated['emergency_request_id'])) {
            $sos = EmergencyRequest::with('shelter')->find((int) $validated['emergency_request_id']);
            if (! $sos) {
                return $this->errorResponse('Emergency SOS request not found.', 404);
            }

            if ($authError = $this->authorizeSosAccess($user, $sos)) {
                return $authError;
            }

            try {
                $result = $this->nearbyService->findNearbyForSos($sos, $user, $options);
            } catch (\InvalidArgumentException $e) {
                return $this->errorResponse($e->getMessage(), 422);
            }

            return $this->successResponse($result, 'Nearby eligible volunteers identified.');
        }

        if (! isset($validated['lat'], $validated['lng'])) {
            return $this->errorResponse('Provide either emergency_request_id or both lat and lng coordinates.', 422, [
                'lat' => ['The lat field is required when emergency_request_id is not provided.'],
                'lng' => ['The lng field is required when emergency_request_id is not provided.'],
            ]);
        }

        try {
            $result = $this->nearbyService->findNearbyForCoordinates(
                (float) $validated['lat'],
                (float) $validated['lng'],
                $user,
                $options
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse($e->getMessage(), 422);
        }

        return $this->successResponse($result, 'Nearby eligible volunteers identified.');
    }

    /**
     * Identify eligible nearby volunteers for a specific emergency SOS alert ID.
     */
    public function forAlert(NearbyVolunteersRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->isAdmin() && ! $user->isOrganization() && ! $user->isCampAdmin())) {
            return $this->errorResponse('Authorized coordinator role (admin, organization, or camp_admin) required.', 403);
        }

        $sos = EmergencyRequest::with('shelter')->find($id);
        if (! $sos) {
            return $this->errorResponse('Emergency SOS request not found.', 404);
        }

        if ($authError = $this->authorizeSosAccess($user, $sos)) {
            return $authError;
        }

        try {
            $result = $this->nearbyService->findNearbyForSos($sos, $user, $request->nearbyOptions());
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse($e->getMessage(), 422);
        }

        return $this->successResponse($result, 'Nearby eligible volunteers identified for emergency alert.');
    }

    /**
     * Enforce camp-level or organization-level ownership before exposing SOS coordinates or candidates.
     */
    private function authorizeSosAccess(User $user, EmergencyRequest $sos): ?JsonResponse
    {
        if ($user->isCampAdmin()) {
            if (! $user->shelter_id || (int) $sos->shelter_id !== (int) $user->shelter_id) {
                return $this->errorResponse('This SOS request does not belong to your assigned relief camp.', 403);
            }

            return null;
        }

        if ($user->isOrganization()) {
            $orgId = (int) ($user->organization_id ?? 0);
            $sosOrgId = $sos->organization_id ?? $sos->shelter?->organization_id;

            if ($orgId <= 0 || $sosOrgId === null || (int) $sosOrgId !== $orgId) {
                return $this->errorResponse('This SOS request does not belong to your organization.', 403);
            }
        }

        return null;
    }
}
