<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Management\StoreShelterV1Request;
use App\Http\Requests\Management\UpdateShelterOccupancyRequest;
use App\Models\Shelter;
use App\Models\VolunteerAssignment;
use App\Support\GeoDistance;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShelterV1Controller extends Controller
{
    use ApiResponse;

    /**
     * Public retrieval of shelters and relief camps.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Shelter::query()->orderBy('shelter_id');

        if ($request->filled('status')) {
            $query->where('status', strtoupper((string) $request->query('status')));
        }
        if ($request->filled('camp_type')) {
            $query->where('camp_type', (string) $request->query('camp_type'));
        }
        if ($request->boolean('has_medical')) {
            $query->where('has_medical', true);
        }

        $shelters = $query->limit(100)->get()->map(fn ($s) => $this->formatShelter($s));

        return $this->successResponse($shelters, 'Shelters and relief camps retrieved.');
    }

    /**
     * Public retrieval of a single shelter or relief camp.
     */
    public function show(int $id): JsonResponse
    {
        $shelter = Shelter::find($id);
        if (!$shelter) {
            return $this->errorResponse('Shelter not found.', 404);
        }

        return $this->successResponse($this->formatShelter($shelter), 'Shelter details retrieved.');
    }

    /**
     * Retrieve nearby shelters sorted by Haversine distance from given coordinates.
     */
    public function nearby(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'radius_km' => ['nullable', 'numeric', 'min:1', 'max:500'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $lat = (float) $validated['lat'];
        $lng = (float) $validated['lng'];
        $radiusKm = (float) ($validated['radius_km'] ?? 50.0);
        $limit = (int) ($validated['limit'] ?? 20);

        $nearby = Shelter::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->where('status', '!=', 'CLOSED')
            ->get()
            ->map(function ($shelter) use ($lat, $lng) {
                $distanceKm = GeoDistance::haversineKm(
                    $lat,
                    $lng,
                    (float) $shelter->latitude,
                    (float) $shelter->longitude
                );

                return array_merge($this->formatShelter($shelter), [
                    'distance_km' => $distanceKm,
                ]);
            })
            ->filter(fn (array $item) => $item['distance_km'] <= $radiusKm)
            ->sortBy('distance_km')
            ->take($limit)
            ->values();

        return $this->successResponse($nearby, 'Nearby shelters retrieved.');
    }

    /**
     * Create a shelter or relief camp (admin / organization only).
     */
    public function store(StoreShelterV1Request $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        $capacity = (int) $validated['capacity'];
        $occupancy = (int) ($validated['current_occupancy'] ?? 0);
        $status = $validated['status'] ?? ($occupancy >= $capacity ? 'FULL' : 'OPEN');

        $shelter = Shelter::create([
            'shelter_name' => $validated['shelter_name'],
            'camp_type' => $validated['camp_type'] ?? 'shelter',
            'area' => $validated['area'],
            'address' => $validated['address'] ?? null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'capacity' => $capacity,
            'current_occupancy' => $occupancy,
            'status' => $status,
            'has_food' => (bool) ($validated['has_food'] ?? true),
            'has_water' => (bool) ($validated['has_water'] ?? true),
            'has_medical' => (bool) ($validated['has_medical'] ?? false),
            'contact_person' => $validated['contact_person'] ?? null,
            'contact_phone' => $validated['contact_phone'] ?? null,
            'organization_id' => $validated['organization_id'] ?? $user?->organization_id,
        ]);

        return $this->successResponse($this->formatShelter($shelter->fresh()), 'Shelter created.', 201);
    }

    /**
     * Update shelter occupancy and supply readiness (admin, organization, or assigned camp volunteer).
     */
    public function updateOccupancy(UpdateShelterOccupancyRequest $request, int $id): JsonResponse
    {
        $shelter = Shelter::find($id);
        if (!$shelter) {
            return $this->errorResponse('Shelter not found.', 404);
        }

        $user = $request->user();
        if (!$this->canManageShelter($user, $shelter)) {
            return $this->errorResponse('You are not authorized to update occupancy for this shelter.', 403);
        }

        $validated = $request->validated();
        $occupancy = (int) $validated['current_occupancy'];
        if ($occupancy > (int) $shelter->capacity) {
            return $this->errorResponse('Current occupancy cannot exceed total shelter capacity.', 422, [
                'current_occupancy' => ["Occupancy cannot exceed capacity ({$shelter->capacity})."],
            ]);
        }

        $nextStatus = $validated['status']
            ?? ($shelter->status === 'CLOSED' ? 'CLOSED' : ($occupancy >= (int) $shelter->capacity ? 'FULL' : 'OPEN'));

        $updates = [
            'current_occupancy' => $occupancy,
            'status' => $nextStatus,
        ];
        foreach (['has_food', 'has_water', 'has_medical'] as $flag) {
            if (array_key_exists($flag, $validated)) {
                $updates[$flag] = (bool) $validated[$flag];
            }
        }

        $shelter->update($updates);

        return $this->successResponse($this->formatShelter($shelter->fresh()), 'Shelter occupancy updated.');
    }

    private function canManageShelter($user, Shelter $shelter): bool
    {
        if (!$user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        if ($user->isOrganization()) {
            return $shelter->organization_id === null || (int) $shelter->organization_id === (int) $user->organization_id;
        }
        if ($user->isVolunteer() && $user->volunteer) {
            $vid = $user->volunteer->volunteer_id;
            if ((int) $user->volunteer->shelter_id === (int) $shelter->shelter_id) {
                return true;
            }

            return VolunteerAssignment::where('volunteer_id', $vid)
                ->where('shelter_id', $shelter->shelter_id)
                ->where('assignment_type', 'relief_camp')
                ->whereIn('status', ['assigned', 'accepted', 'in_progress'])
                ->exists();
        }

        return false;
    }

    private function formatShelter(Shelter $shelter): array
    {
        $available = max(0, (int) $shelter->capacity - (int) $shelter->current_occupancy);

        return [
            'shelter_id' => $shelter->shelter_id,
            'shelter_name' => $shelter->shelter_name,
            'camp_type' => $shelter->camp_type ?? 'shelter',
            'area' => $shelter->area,
            'address' => $shelter->address,
            'latitude' => $shelter->latitude,
            'longitude' => $shelter->longitude,
            'capacity' => (int) $shelter->capacity,
            'current_occupancy' => (int) $shelter->current_occupancy,
            'available_capacity' => $available,
            'status' => $shelter->status,
            'has_food' => (bool) ($shelter->has_food ?? true),
            'has_water' => (bool) ($shelter->has_water ?? true),
            'has_medical' => (bool) ($shelter->has_medical ?? false),
            'organization_id' => $shelter->organization_id,
            'contact_person' => $shelter->contact_person,
            'contact_phone' => $shelter->contact_phone,
        ];
    }
}
