<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Management\StoreDisasterEventRequest;
use App\Models\DisasterEvent;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DisasterEventV1Controller extends Controller
{
    use ApiResponse;

    /**
     * Public retrieval of disaster events (defaults to active filter if requested).
     */
    public function index(Request $request): JsonResponse
    {
        $query = DisasterEvent::query()->orderByDesc('started_at')->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', strtolower((string) $request->query('status')));
        }
        if ($request->filled('type')) {
            $query->where('type', (string) $request->query('type'));
        }
        if ($request->filled('severity')) {
            $query->where('severity', strtolower((string) $request->query('severity')));
        }

        $events = $query->limit(100)->get()->map(fn ($event) => $this->formatEvent($event));

        return $this->successResponse($events, 'Disaster events retrieved.');
    }

    /**
     * Public retrieval of a single disaster event's details.
     */
    public function show(int $id): JsonResponse
    {
        $event = DisasterEvent::find($id);
        if (!$event) {
            return $this->errorResponse('Disaster event not found.', 404);
        }

        return $this->successResponse($this->formatEvent($event), 'Disaster event details retrieved.');
    }

    /**
     * Create a disaster event (admin / organization only).
     */
    public function store(StoreDisasterEventRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $baseSlug = Str::slug($validated['title']);
        $slug = $baseSlug . '-' . strtolower(Str::random(6));

        $event = DisasterEvent::create([
            'title' => $validated['title'],
            'slug' => $slug,
            'type' => $validated['type'],
            'severity' => strtolower($validated['severity']),
            'status' => strtolower($validated['status'] ?? 'active'),
            'description' => $validated['description'] ?? null,
            'location_name' => $validated['location_name'],
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'radius_km' => $validated['radius_km'] ?? null,
            'affected_population' => (int) ($validated['affected_population'] ?? 0),
            'started_at' => $validated['started_at'] ?? now(),
            'ended_at' => $validated['ended_at'] ?? null,
            'created_by' => $request->user()?->id,
        ]);

        return $this->successResponse($this->formatEvent($event), 'Disaster event created.', 201);
    }

    /**
     * Update an existing disaster event (admin / organization only).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || (!$user->isAdmin() && !$user->isOrganization())) {
            return $this->errorResponse('Administrator or organization permission required.', 403);
        }

        $event = DisasterEvent::find($id);
        if (!$event) {
            return $this->errorResponse('Disaster event not found.', 404);
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'min:3', 'max:200'],
            'type' => ['sometimes', 'string', 'max:100'],
            'severity' => ['sometimes', 'string', 'in:low,medium,high,critical'],
            'status' => ['sometimes', 'string', 'in:active,monitoring,resolved,closed'],
            'description' => ['nullable', 'string', 'max:2000'],
            'location_name' => ['sometimes', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'radius_km' => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'affected_population' => ['nullable', 'integer', 'min:0'],
            'started_at' => ['nullable', 'date'],
            'ended_at' => ['nullable', 'date'],
        ]);

        $event->update($validated);

        return $this->successResponse($this->formatEvent($event->fresh()), 'Disaster event updated.');
    }

    private function formatEvent(DisasterEvent $event): array
    {
        return [
            'id' => $event->id,
            'title' => $event->title,
            'slug' => $event->slug,
            'type' => $event->type,
            'severity' => $event->severity,
            'status' => $event->status,
            'description' => $event->description,
            'location_name' => $event->location_name,
            'latitude' => $event->latitude,
            'longitude' => $event->longitude,
            'radius_km' => $event->radius_km,
            'affected_population' => (int) ($event->affected_population ?? 0),
            'started_at' => $event->started_at?->toIso8601String(),
            'ended_at' => $event->ended_at?->toIso8601String(),
            'created_at' => $event->created_at?->toIso8601String(),
        ];
    }
}
