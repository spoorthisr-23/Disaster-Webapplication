<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Management\NearbyVolunteersRequest;
use App\Models\EmergencyRequest;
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
        $options = [
            'radius_km' => $validated['radius_km'] ?? null,
            'freshness_minutes' => $validated['freshness_minutes'] ?? null,
            'limit' => $validated['limit'] ?? null,
            'skill' => $validated['skill'] ?? null,
            'organization_id' => $validated['organization_id'] ?? null,
            'shelter_id' => $validated['shelter_id'] ?? null,
        ];

        if (! empty($validated['emergency_request_id'])) {
            $sos = EmergencyRequest::with('shelter')->find((int) $validated['emergency_request_id']);
            if (! $sos) {
                return $this->errorResponse('Emergency SOS request not found.', 404);
            }

            if ($user->isCampAdmin() && (int) $sos->shelter_id !== (int) $user->shelter_id) {
                return $this->errorResponse('This SOS request does not belong to your assigned relief camp.', 403);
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

        if ($user->isCampAdmin() && (int) $sos->shelter_id !== (int) $user->shelter_id) {
            return $this->errorResponse('This SOS request does not belong to your assigned relief camp.', 403);
        }

        $validated = $request->validated();

        try {
            $result = $this->nearbyService->findNearbyForSos($sos, $user, [
                'radius_km' => $validated['radius_km'] ?? null,
                'freshness_minutes' => $validated['freshness_minutes'] ?? null,
                'limit' => $validated['limit'] ?? null,
                'skill' => $validated['skill'] ?? null,
                'organization_id' => $validated['organization_id'] ?? null,
                'shelter_id' => $validated['shelter_id'] ?? null,
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse($e->getMessage(), 422);
        }

        return $this->successResponse($result, 'Nearby eligible volunteers identified for emergency alert.');
    }
}
