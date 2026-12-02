<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Emergency\StoreEmergencyAlertRequest;
use App\Http\Requests\Emergency\UpdateEmergencyAlertStatusRequest;
use App\Models\EmergencyRequest;
use App\Services\EmergencyAlertService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class EmergencyAlertController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly EmergencyAlertService $alertService)
    {
    }

    /**
     * Public one-tap SOS endpoint (no login or citizen registration required).
     */
    public function store(StoreEmergencyAlertRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $clientMessageId = trim((string) $validated['client_message_id']);

        // Exact retry-safe idempotency: if this client_message_id was already accepted, return it safely.
        $existing = EmergencyRequest::where('client_message_id', $clientMessageId)->first();
        if ($existing) {
            return $this->successResponse(
                $this->formatPublicAlert($existing, true, $validated['latitude'] ?? $existing->latitude, $validated['longitude'] ?? $existing->longitude),
                'Emergency SOS already received.',
                200
            );
        }

        // Abuse/flood guard against rapid identical SOS spam with rotating client_message_id values.
        $floodKey = $this->buildFloodFingerprintKey(
            (string) $request->ip(),
            $validated['latitude'] ?? null,
            $validated['longitude'] ?? null,
            $validated['message'] ?? null
        );

        if (Cache::has($floodKey)) {
            return $this->errorResponse(
                'A matching emergency SOS was just received from this device. Please wait a few seconds before sending a new alert.',
                429
            );
        }

        $result = $this->alertService->ingestSosAlert($validated, 'android_sos');
        $alert = $result['alert'];

        Cache::put($floodKey, $alert->request_number, now()->addSeconds(10));

        return $this->successResponse(
            $this->formatPublicAlert($alert, $result['duplicate'], $alert->latitude, $alert->longitude),
            $result['duplicate'] ? 'Emergency SOS already received.' : 'Emergency SOS alert submitted successfully.',
            $result['duplicate'] ? 200 : 201
        );
    }

    /**
     * Public anonymous tracking endpoint by server-generated tracking code.
     * Omits personal contact fields to protect affected people's privacy.
     */
    public function track(string $trackingCode): JsonResponse
    {
        $normalizedCode = strtoupper(trim($trackingCode));
        $alert = EmergencyRequest::with(['statusHistories', 'assignedVolunteer'])
            ->where('request_number', $normalizedCode)
            ->first();

        if (!$alert) {
            return $this->errorResponse('Emergency tracking code not found.', 404);
        }

        return $this->successResponse([
            'tracking_code' => $alert->request_number,
            'alert_type' => $alert->request_type,
            'status' => $alert->status,
            'source' => $alert->source ?? 'web',
            'hop_count' => (int) ($alert->hop_count ?? 0),
            'captured_at' => $alert->captured_at?->toIso8601String(),
            'received_at' => ($alert->received_at ?? $alert->created_at)?->toIso8601String(),
            'synced_at' => $alert->synced_at?->toIso8601String(),
            'responder_assigned' => $alert->assigned_volunteer_id !== null,
            'assigned_volunteer_code' => $alert->assignedVolunteer?->volunteer_code,
            'status_history' => $alert->statusHistories->map(fn ($h) => [
                'from_status' => $h->from_status,
                'to_status' => $h->to_status,
                'note' => $h->note,
                'changed_at' => $h->changed_at?->toIso8601String(),
            ])->values()->all(),
        ], 'Emergency alert tracking details retrieved.');
    }

    /**
     * Authenticated list of emergency alerts/requests for volunteers, org admins, and admins.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = EmergencyRequest::with(['assignedVolunteer', 'disasterEvent', 'shelter'])
            ->orderByDesc('id');

        if ($user && $user->isOrganization() && $user->organization_id) {
            $query->where(function ($q) use ($user) {
                $q->where('organization_id', $user->organization_id)
                    ->orWhereNull('organization_id');
            });
        }

        if ($request->filled('status')) {
            $query->where('status', strtolower((string) $request->query('status')));
        }
        if ($request->filled('source')) {
            $query->where('source', (string) $request->query('source'));
        }
        if ($request->filled('alert_type')) {
            $query->where('request_type', (string) $request->query('alert_type'));
        }

        $alerts = $query->limit(100)->get()->map(fn ($alert) => $this->formatAuthenticatedAlert($alert));

        return $this->successResponse($alerts, 'Emergency alerts retrieved.');
    }

    /**
     * Authenticated alert details including status timeline.
     */
    public function show(int $id): JsonResponse
    {
        $alert = EmergencyRequest::with(['assignedVolunteer', 'statusHistories', 'disasterEvent', 'shelter'])->find($id);
        if (!$alert) {
            return $this->errorResponse('Emergency alert not found.', 404);
        }

        return $this->successResponse($this->formatAuthenticatedAlert($alert, true), 'Emergency alert retrieved.');
    }

    /**
     * Authenticated emergency request status update with transition validation and audit log.
     */
    public function updateStatus(UpdateEmergencyAlertStatusRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        $alert = EmergencyRequest::find($id);
        if (!$alert) {
            return $this->errorResponse('Emergency alert not found.', 404);
        }

        if ($user->isVolunteer()) {
            $volunteer = $user->volunteer;
            if (!$volunteer || (int) $alert->assigned_volunteer_id !== (int) $volunteer->volunteer_id) {
                return $this->errorResponse('Volunteers can only update alerts assigned to them.', 403);
            }
        }

        try {
            $updated = $this->alertService->transitionStatus(
                $alert,
                (string) $request->input('status'),
                $user->id,
                $request->input('note')
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse($e->getMessage(), 422);
        }

        return $this->successResponse(
            $this->formatAuthenticatedAlert($updated, true),
            'Emergency alert status updated.'
        );
    }

    private function formatPublicAlert(
        EmergencyRequest $alert,
        bool $duplicate,
        ?float $latitude,
        ?float $longitude
    ): array {
        return [
            'tracking_code' => $alert->request_number,
            'client_message_id' => $alert->client_message_id,
            'alert_type' => $alert->request_type,
            'message' => $alert->description,
            'status' => $alert->status,
            'latitude' => $alert->latitude,
            'longitude' => $alert->longitude,
            'captured_at' => $alert->captured_at?->toIso8601String(),
            'received_at' => ($alert->received_at ?? $alert->created_at)?->toIso8601String(),
            'duplicate' => $duplicate,
            'nearby_shelters' => $this->alertService->findNearbyShelters($latitude, $longitude),
        ];
    }

    private function formatAuthenticatedAlert(EmergencyRequest $alert, bool $includeHistory = false): array
    {
        $data = [
            'id' => $alert->id,
            'tracking_code' => $alert->request_number,
            'client_message_id' => $alert->client_message_id,
            'alert_type' => $alert->request_type,
            'message' => $alert->description,
            'status' => $alert->status,
            'priority' => $alert->priority,
            'source' => $alert->source ?? 'web',
            'hop_count' => (int) ($alert->hop_count ?? 0),
            'latitude' => $alert->latitude,
            'longitude' => $alert->longitude,
            'location_name' => $alert->location_name,
            'disaster_event_id' => $alert->disaster_event_id,
            'shelter_id' => $alert->shelter_id,
            'assigned_volunteer_id' => $alert->assigned_volunteer_id,
            'captured_at' => $alert->captured_at?->toIso8601String(),
            'received_at' => ($alert->received_at ?? $alert->created_at)?->toIso8601String(),
            'synced_at' => $alert->synced_at?->toIso8601String(),
        ];

        if ($includeHistory && $alert->relationLoaded('statusHistories')) {
            $data['status_history'] = $alert->statusHistories->map(fn ($h) => [
                'from_status' => $h->from_status,
                'to_status' => $h->to_status,
                'note' => $h->note,
                'changed_at' => $h->changed_at?->toIso8601String(),
            ])->values()->all();
        }

        return $data;
    }

    private function buildFloodFingerprintKey(string $ip, mixed $lat, mixed $lng, mixed $message): string
    {
        $roundedLat = $lat !== null ? number_format((float) $lat, 4, '.', '') : 'none';
        $roundedLng = $lng !== null ? number_format((float) $lng, 4, '.', '') : 'none';
        $normalizedMessage = strtolower(trim((string) $message));

        return 'sos_flood:' . sha1("{$ip}|{$roundedLat}|{$roundedLng}|{$normalizedMessage}");
    }
}
