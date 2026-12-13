<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Emergency\CancelSosRequest;
use App\Http\Requests\Emergency\StoreEmergencyAlertRequest;
use App\Http\Requests\Emergency\StorePublicSosRequest;
use App\Http\Requests\Emergency\UpdateEmergencyAlertStatusRequest;
use App\Models\EmergencyRequest;
use App\Services\EmergencyAlertService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * @tags Emergency SOS
 */
class EmergencyAlertController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly EmergencyAlertService $alertService)
    {
    }

    /**
     * Public one-tap SOS endpoint (no login or citizen registration required).
     * Starts at `submitted` for backwards compatibility and associates the nearest open camp when GPS is provided.
     *
     * @unauthenticated
     */
    public function store(StoreEmergencyAlertRequest $request): JsonResponse
    {
        return $this->handlePublicSosSubmission(
            $request->validated(),
            (string) $request->ip(),
            'submitted'
        );
    }

    /**
     * Phase 2 public GPS-enabled SOS intake endpoint (no login required).
     * Requires GPS coordinates, accepts emergency details & required resources,
     * generates a unique tracking code, associates the best matching relief camp, and starts at `pending`.
     *
     * @unauthenticated
     */
    public function storeV1(StorePublicSosRequest $request): JsonResponse
    {
        $validated = $request->validated();
        if (empty($validated['client_message_id'])) {
            $validated['client_message_id'] = 'sos-' . (string) Str::uuid();
        }

        return $this->handlePublicSosSubmission(
            $validated,
            (string) $request->ip(),
            'pending'
        );
    }

    /**
     * Public anonymous tracking endpoint by server-generated tracking code.
     * Omits personal contact fields to protect affected people's privacy.
     *
     * @unauthenticated
     */
    public function track(string $trackingCode): JsonResponse
    {
        $normalizedCode = strtoupper(trim($trackingCode));
        $alert = EmergencyRequest::with([
            'statusHistories',
            'assignedVolunteer',
            'shelter',
            'assignments.volunteer',
        ])
            ->where('request_number', $normalizedCode)
            ->first();

        if (!$alert) {
            return $this->errorResponse('Emergency tracking code not found.', 404);
        }

        $team = $this->formatTeamAssignments($alert, true);
        $codes = array_values(array_unique(array_filter(array_column($team, 'volunteer_code'))));

        return $this->successResponse([
            'tracking_code' => $alert->request_number,
            'alert_type' => $alert->request_type,
            'emergency_type' => $alert->emergency_type,
            'priority' => $alert->priority,
            'people_affected' => (int) ($alert->people_affected ?? 1),
            'required_resources' => $alert->required_resources ?? [],
            'status' => $alert->status,
            'source' => $alert->source ?? 'web',
            'hop_count' => (int) ($alert->hop_count ?? 0),
            'location_name' => $alert->location_name,
            'latitude' => $alert->latitude,
            'longitude' => $alert->longitude,
            'associated_camp' => $this->formatAssociatedCamp($alert),
            'captured_at' => $alert->captured_at?->toIso8601String(),
            'received_at' => ($alert->received_at ?? $alert->created_at)?->toIso8601String(),
            'synced_at' => $alert->synced_at?->toIso8601String(),
            'cancelled_at' => $alert->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $alert->cancellation_reason,
            'responder_assigned' => $alert->assigned_volunteer_id !== null || count($team) > 0,
            'assigned_volunteer_code' => $alert->assignedVolunteer?->volunteer_code ?? ($codes[0] ?? null),
            'assigned_volunteer_codes' => $codes,
            'assigned_volunteers' => $team,
            'status_history' => $alert->statusHistories->map(fn ($h) => [
                'from_status' => $h->from_status,
                'to_status' => $h->to_status,
                'note' => $h->note,
                'changed_at' => $h->changed_at?->toIso8601String(),
            ])->values()->all(),
        ], 'Emergency alert tracking details retrieved.');
    }

    /**
     * Cancel an active public SOS anonymously by verifying its matching client_message_id proof.
     *
     * @unauthenticated
     */
    public function cancelPublic(CancelSosRequest $request, string $trackingCode): JsonResponse
    {
        $normalizedCode = strtoupper(trim($trackingCode));
        $alert = EmergencyRequest::with('shelter')->where('request_number', $normalizedCode)->first();

        if (! $alert) {
            return $this->errorResponse('Emergency tracking code not found.', 404);
        }

        $providedClientId = trim((string) $request->validated('client_message_id'));
        if (! $alert->client_message_id || ! hash_equals((string) $alert->client_message_id, $providedClientId)) {
            return $this->errorResponse('Client message verification failed for this tracking code.', 403);
        }

        try {
            $updated = $this->alertService->cancelAlert(
                $alert,
                null,
                $request->validated('reason')
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse($e->getMessage(), 422);
        }

        return $this->successResponse([
            'tracking_code' => $updated->request_number,
            'status' => $updated->status,
            'cancelled_at' => $updated->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $updated->cancellation_reason,
            'associated_camp' => $this->formatAssociatedCamp($updated),
        ], 'Emergency SOS request cancelled.');
    }

    /**
     * Authenticated list of emergency alerts/requests scoped to the caller's role, organization, or camp.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = EmergencyRequest::with(['assignedVolunteer', 'disasterEvent', 'shelter', 'assignments.volunteer'])
            ->orderByDesc('id');

        if ($user->isAdmin()) {
            // System-wide visibility for Main Admin
        } elseif ($user->isOrganization()) {
            if (!$user->organization_id) {
                return $this->errorResponse('No organization is linked to this account.', 403);
            }
            $orgId = (int) $user->organization_id;
            $query->where(function ($q) use ($orgId) {
                $q->where('organization_id', $orgId)
                    ->orWhereHas('shelter', fn ($sq) => $sq->where('organization_id', $orgId));
            });
        } elseif ($user->isCampAdmin()) {
            if (!$user->shelter_id) {
                return $this->errorResponse('No relief camp is linked to this Camp Admin account.', 403);
            }
            $query->where('shelter_id', (int) $user->shelter_id);
        } elseif ($user->isVolunteer()) {
            $volunteer = $user->resolveVolunteer();
            if (!$volunteer) {
                return $this->errorResponse('Volunteer profile not found.', 404);
            }
            $volId = (int) $volunteer->volunteer_id;
            $query->where(function ($q) use ($volId) {
                $q->where('assigned_volunteer_id', $volId)
                    ->orWhereHas('activeEmergencyAssignments', fn ($aq) => $aq->where('volunteer_id', $volId));
            });
        } else {
            return $this->errorResponse('Unauthorized role.', 403);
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
     * Authenticated alert details including status timeline (role & tenant scoped).
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $alert = EmergencyRequest::with(['assignedVolunteer', 'statusHistories', 'disasterEvent', 'shelter', 'assignments.volunteer'])->find($id);
        if (!$alert) {
            return $this->errorResponse('Emergency alert not found.', 404);
        }

        if (!$this->canAccessAlert($request->user(), $alert)) {
            return $this->errorResponse('You are not authorized to access this emergency alert.', 403);
        }

        return $this->successResponse($this->formatAuthenticatedAlert($alert, true), 'Emergency alert retrieved.');
    }

    /**
     * Authenticated emergency request status update with transition validation, tenant isolation, and audit log.
     */
    public function updateStatus(UpdateEmergencyAlertStatusRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        $alert = EmergencyRequest::with('shelter')->find($id);
        if (!$alert) {
            return $this->errorResponse('Emergency alert not found.', 404);
        }

        if (!$this->canAccessAlert($user, $alert)) {
            $msg = $user->isVolunteer()
                ? 'Volunteers can only update alerts assigned to them.'
                : 'You are not authorized to update this emergency alert.';

            return $this->errorResponse($msg, 403);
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

    private function canAccessAlert($user, EmergencyRequest $alert): bool
    {
        if (!$user || $user->is_active === false) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        $alert->loadMissing('shelter');

        if ($user->isOrganization()) {
            if (!$user->organization_id) {
                return false;
            }
            $orgId = (int) $user->organization_id;

            return (int) ($alert->organization_id ?? 0) === $orgId
                || (int) ($alert->shelter?->organization_id ?? 0) === $orgId;
        }

        if ($user->isCampAdmin()) {
            return $user->shelter_id !== null
                && (int) $alert->shelter_id === (int) $user->shelter_id;
        }

        if ($user->isVolunteer()) {
            $volunteer = $user->resolveVolunteer();
            if (! $volunteer) {
                return false;
            }
            $volId = (int) $volunteer->volunteer_id;

            return (int) $alert->assigned_volunteer_id === $volId
                || $alert->activeEmergencyAssignments()->where('volunteer_id', $volId)->exists();
        }

        return false;
    }

    private function handlePublicSosSubmission(array $validated, string $ip, string $initialStatus): JsonResponse
    {
        $clientMessageId = trim((string) $validated['client_message_id']);

        $existing = EmergencyRequest::with('shelter')->where('client_message_id', $clientMessageId)->first();
        if ($existing) {
            return $this->successResponse(
                $this->formatPublicAlert($existing, true, $validated['latitude'] ?? $existing->latitude, $validated['longitude'] ?? $existing->longitude),
                'Emergency SOS already received.',
                200
            );
        }

        $floodKey = $this->buildFloodFingerprintKey(
            $ip,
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

        $result = $this->alertService->ingestSosAlert($validated, 'android_sos', null, null, $initialStatus);
        $alert = $result['alert'];

        Cache::put($floodKey, $alert->request_number, now()->addSeconds(10));

        return $this->successResponse(
            $this->formatPublicAlert($alert, $result['duplicate'], $alert->latitude, $alert->longitude),
            $result['duplicate'] ? 'Emergency SOS already received.' : 'Emergency SOS alert submitted successfully.',
            $result['duplicate'] ? 200 : 201
        );
    }

    private function formatPublicAlert(
        EmergencyRequest $alert,
        bool $duplicate,
        ?float $latitude,
        ?float $longitude
    ): array {
        $alert->loadMissing('shelter');

        return [
            'tracking_code' => $alert->request_number,
            'client_message_id' => $alert->client_message_id,
            'alert_type' => $alert->request_type,
            'emergency_type' => $alert->emergency_type,
            'priority' => $alert->priority,
            'people_affected' => (int) ($alert->people_affected ?? 1),
            'required_resources' => $alert->required_resources ?? [],
            'message' => $alert->description,
            'status' => $alert->status,
            'location_name' => $alert->location_name,
            'latitude' => $alert->latitude,
            'longitude' => $alert->longitude,
            'associated_camp' => $this->formatAssociatedCamp($alert),
            'captured_at' => $alert->captured_at?->toIso8601String(),
            'received_at' => ($alert->received_at ?? $alert->created_at)?->toIso8601String(),
            'duplicate' => $duplicate,
            'nearby_shelters' => $this->alertService->findNearbyShelters($latitude, $longitude),
        ];
    }

    private function formatAuthenticatedAlert(EmergencyRequest $alert, bool $includeHistory = false): array
    {
        $alert->loadMissing(['shelter', 'assignments.volunteer']);
        $team = $this->formatTeamAssignments($alert, false);

        $data = [
            'id' => $alert->id,
            'tracking_code' => $alert->request_number,
            'client_message_id' => $alert->client_message_id,
            'alert_type' => $alert->request_type,
            'emergency_type' => $alert->emergency_type,
            'priority' => $alert->priority,
            'people_affected' => (int) ($alert->people_affected ?? 1),
            'required_resources' => $alert->required_resources ?? [],
            'message' => $alert->description,
            'status' => $alert->status,
            'source' => $alert->source ?? 'web',
            'hop_count' => (int) ($alert->hop_count ?? 0),
            'latitude' => $alert->latitude,
            'longitude' => $alert->longitude,
            'navigation_url' => ($alert->latitude !== null && $alert->longitude !== null)
                ? sprintf('https://www.google.com/maps/dir/?api=1&destination=%s,%s', (float) $alert->latitude, (float) $alert->longitude)
                : null,
            'location_name' => $alert->location_name,
            'disaster_event_id' => $alert->disaster_event_id,
            'shelter_id' => $alert->shelter_id,
            'associated_camp' => $this->formatAssociatedCamp($alert),
            'assigned_volunteer_id' => $alert->assigned_volunteer_id,
            'assigned_volunteers' => $team,
            'captured_at' => $alert->captured_at?->toIso8601String(),
            'received_at' => ($alert->received_at ?? $alert->created_at)?->toIso8601String(),
            'synced_at' => $alert->synced_at?->toIso8601String(),
            'cancelled_at' => $alert->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $alert->cancellation_reason,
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

    /**
     * Format active and completed emergency-request team assignments consistently.
     *
     * @return array<int, array<string, mixed>>
     */
    private function formatTeamAssignments(EmergencyRequest $alert, bool $publicOnly): array
    {
        $alert->loadMissing('assignments.volunteer');

        return $alert->assignments
            ->where('assignment_type', 'emergency_request')
            ->whereIn('status', ['assigned', 'accepted', 'in_progress', 'completed'])
            ->sortBy('id')
            ->map(function ($a) use ($publicOnly) {
                $code = $a->volunteer?->volunteer_code ?? ('VOL-' . $a->volunteer_id);

                if ($publicOnly) {
                    return [
                        'volunteer_code' => $code,
                        'assistance_category' => $a->assistance_category,
                        'status' => $a->status,
                    ];
                }

                return [
                    'assignment_id' => $a->id,
                    'volunteer_id' => $a->volunteer_id,
                    'volunteer_code' => $code,
                    'name' => $a->volunteer?->name,
                    'assistance_category' => $a->assistance_category,
                    'status' => $a->status,
                    'notes' => $a->notes,
                ];
            })
            ->values()
            ->all();
    }

    private function formatAssociatedCamp(EmergencyRequest $alert): ?array
    {
        if (! $alert->shelter_id || ! $alert->shelter) {
            return null;
        }

        return [
            'shelter_id' => $alert->shelter->shelter_id,
            'shelter_name' => $alert->shelter->shelter_name,
            'area' => $alert->shelter->area,
            'status' => $alert->shelter->status,
            'distance_km' => $alert->camp_distance_km !== null ? (float) $alert->camp_distance_km : null,
        ];
    }

    private function buildFloodFingerprintKey(string $ip, mixed $lat, mixed $lng, mixed $message): string
    {
        $roundedLat = $lat !== null ? number_format((float) $lat, 4, '.', '') : 'none';
        $roundedLng = $lng !== null ? number_format((float) $lng, 4, '.', '') : 'none';
        $normalizedMessage = strtolower(trim((string) $message));

        return 'sos_flood:' . sha1("{$ip}|{$roundedLat}|{$roundedLng}|{$normalizedMessage}");
    }
}
