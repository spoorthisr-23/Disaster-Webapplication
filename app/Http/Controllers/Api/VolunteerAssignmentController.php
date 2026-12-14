<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assignment\RejectAssignmentRequest;
use App\Http\Requests\Assignment\StoreActivityReportRequest;
use App\Http\Requests\Assignment\StoreAssignmentRequest;
use App\Http\Requests\Assignment\UpdateAssignmentStatusRequest;
use App\Models\EmergencyRequest;
use App\Models\EmergencyRequestStatusHistory;
use App\Models\Shelter;
use App\Models\Volunteer;
use App\Models\VolunteerActivityReport;
use App\Models\VolunteerAssignment;
use App\Services\EmergencyAlertService;
use App\Services\InventoryReservationService;
use App\Services\VolunteerDispatchService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VolunteerAssignmentController extends Controller
{
    use ApiResponse;

    private const ACTIVE_STATUSES = ['assigned', 'accepted', 'in_progress'];

    public function __construct(
        private readonly EmergencyAlertService $alertService,
        private readonly VolunteerDispatchService $dispatchService,
        private readonly InventoryReservationService $reservationService,
    ) {
    }

    /**
     * Admin or Organization assigns a volunteer to an emergency request or relief camp,
     * rejecting conflicting active emergency assignments.
     */
    public function store(StoreAssignmentRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $volunteer = Volunteer::with('user')->findOrFail((int) $validated['volunteer_id']);
        $type = $validated['assignment_type'];
        $user = $request->user();

        if ($user->isOrganization()) {
            if (!$user->organization_id) {
                return $this->errorResponse('No active organization linked to this account.', 403);
            }
            if ($volunteer->organization_id === null || (int) $volunteer->organization_id !== (int) $user->organization_id) {
                return $this->errorResponse('You cannot assign a volunteer outside your organization.', 403);
            }
        }

        if ($type === 'emergency_request') {
            $requestId = (int) $validated['emergency_request_id'];
            $alert = EmergencyRequest::with('shelter')->findOrFail($requestId);

            if ($user->isOrganization()) {
                $alertOrgId = $alert->organization_id ?? $alert->shelter?->organization_id;
                if ($alertOrgId === null || (int) $alertOrgId !== (int) $user->organization_id) {
                    return $this->errorResponse('This emergency request does not belong to your organization.', 403);
                }
            }

            try {
                $assignment = $this->dispatchService->assignVolunteerToEmergency(
                    $volunteer,
                    $alert,
                    $user,
                    $validated['notes'] ?? null,
                    null,
                    $request->input('assistance_category')
                );
            } catch (\RuntimeException $e) {
                return $this->errorResponse($e->getMessage(), 409);
            }

            return $this->successResponse($this->formatAssignment($assignment), 'Volunteer assigned to emergency request.', 201);
        }

        // Relief camp assignment
        $shelterId = (int) $validated['shelter_id'];
        $shelter = Shelter::findOrFail($shelterId);

        if ($user->isOrganization() && ($shelter->organization_id === null || (int) $shelter->organization_id !== (int) $user->organization_id)) {
            return $this->errorResponse('This relief camp does not belong to your organization.', 403);
        }

        $duplicateCamp = VolunteerAssignment::where('volunteer_id', $volunteer->volunteer_id)
            ->where('shelter_id', $shelterId)
            ->where('assignment_type', 'relief_camp')
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->exists();

        if ($duplicateCamp) {
            return $this->errorResponse('Volunteer already has an active assignment at this relief camp.', 409);
        }

        $assignment = DB::transaction(function () use ($volunteer, $shelter, $shelterId, $user, $validated) {
            $assignment = VolunteerAssignment::create([
                'volunteer_id' => $volunteer->volunteer_id,
                'emergency_request_id' => null,
                'shelter_id' => $shelterId,
                'assigned_by' => $user->id,
                'assignment_type' => 'relief_camp',
                'status' => 'assigned',
                'notes' => $validated['notes'] ?? null,
                'assigned_at' => now(),
            ]);

            $targetOrgId = $shelter->organization_id ?? $volunteer->organization_id;
            $hasActiveEmergency = VolunteerAssignment::where('volunteer_id', $volunteer->volunteer_id)
                ->where('assignment_type', 'emergency_request')
                ->whereIn('status', self::ACTIVE_STATUSES)
                ->exists();

            // Camp affiliation preserves emergency SOS availability unless already on an emergency duty.
            $volunteerUpdates = [
                'shelter_id' => $shelterId,
                'organization_id' => $targetOrgId,
            ];
            if (! $hasActiveEmergency && strtolower((string) ($volunteer->assignment_status ?? 'available')) === 'assigned') {
                $volunteerUpdates['assignment_status'] = 'available';
            }
            $volunteer->update($volunteerUpdates);

            if ($volunteer->user) {
                $volunteer->user->update([
                    'shelter_id' => $shelterId,
                    'organization_id' => $targetOrgId,
                ]);
            }

            return $assignment->fresh(['volunteer', 'shelter']);
        });

        return $this->successResponse($this->formatAssignment($assignment), 'Volunteer assigned to relief camp.', 201);
    }

    /**
     * Retrieve assignments belonging to the authenticated volunteer.
     */
    public function myAssignments(Request $request): JsonResponse
    {
        $volunteer = $this->requireVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $query = VolunteerAssignment::with(['emergencyRequest', 'shelter'])
            ->where('volunteer_id', $volunteer->volunteer_id)
            ->orderByDesc('assigned_at')
            ->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', strtolower((string) $request->query('status')));
        }
        if ($request->filled('assignment_type')) {
            $query->where('assignment_type', (string) $request->query('assignment_type'));
        }

        $items = $query->get()->map(fn ($a) => $this->formatAssignment($a));

        return $this->successResponse($items, 'Volunteer assignments retrieved.');
    }

    /**
     * Retrieve relief camps assigned to the authenticated volunteer.
     */
    public function myCamps(Request $request): JsonResponse
    {
        $volunteer = $this->requireVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $campAssignments = VolunteerAssignment::with('shelter')
            ->where('volunteer_id', $volunteer->volunteer_id)
            ->where('assignment_type', 'relief_camp')
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->get();

        $camps = $campAssignments->map(function ($assignment) {
            $s = $assignment->shelter;
            if (!$s) {
                return null;
            }

            return [
                'assignment_id' => $assignment->id,
                'assignment_status' => $assignment->status,
                'shelter_id' => $s->shelter_id,
                'shelter_name' => $s->shelter_name,
                'camp_type' => $s->camp_type ?? 'shelter',
                'area' => $s->area,
                'address' => $s->address,
                'latitude' => $s->latitude,
                'longitude' => $s->longitude,
                'capacity' => (int) $s->capacity,
                'current_occupancy' => (int) $s->current_occupancy,
                'available_capacity' => max(0, (int) $s->capacity - (int) $s->current_occupancy),
                'status' => $s->status,
                'has_food' => (bool) ($s->has_food ?? true),
                'has_water' => (bool) ($s->has_water ?? true),
                'has_medical' => (bool) ($s->has_medical ?? false),
            ];
        })->filter()->values();

        return $this->successResponse($camps, 'Assigned relief camps retrieved.');
    }

    /**
     * Authenticated volunteer accepts an assignment.
     */
    public function accept(Request $request, int $id): JsonResponse
    {
        $volunteer = $this->requireVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $assignment = VolunteerAssignment::find($id);
        if (!$assignment) {
            return $this->errorResponse('Assignment not found.', 404);
        }
        if ((int) $assignment->volunteer_id !== (int) $volunteer->volunteer_id) {
            return $this->errorResponse('You can only respond to your own assignments.', 403);
        }
        if ($assignment->status !== 'assigned') {
            return $this->errorResponse("Cannot accept assignment in '{$assignment->status}' state.", 422);
        }

        $updated = DB::transaction(function () use ($assignment, $volunteer, $request) {
            $assignment->update([
                'status' => 'accepted',
                'responded_at' => now(),
            ]);

            // Relief camp acceptance must not mark the volunteer unavailable for SOS dispatches.
            if ($assignment->assignment_type === 'emergency_request') {
                $volunteer->update([
                    'is_available' => false,
                    'assignment_status' => 'busy',
                ]);
            }

            if ($assignment->emergency_request_id) {
                $alert = EmergencyRequest::find($assignment->emergency_request_id);
                if ($alert) {
                    $curStatus = strtolower((string) $alert->status);
                    if (in_array($curStatus, ['submitted', 'pending', 'processing', 'assigned'], true)) {
                        $this->alertService->transitionStatus(
                            $alert,
                            'accepted',
                            $request->user()->id,
                            'Volunteer accepted assignment.'
                        );
                    } else {
                        EmergencyRequestStatusHistory::create([
                            'emergency_request_id' => $alert->id,
                            'from_status' => $curStatus,
                            'to_status' => $curStatus,
                            'changed_by' => $request->user()->id,
                            'note' => 'Team volunteer accepted assignment.',
                            'changed_at' => now(),
                        ]);
                    }
                }
            }

            return $assignment->fresh(['emergencyRequest', 'shelter']);
        });

        return $this->successResponse($this->formatAssignment($updated), 'Assignment accepted.');
    }

    /**
     * Authenticated volunteer rejects an assignment with a reason.
     */
    public function reject(RejectAssignmentRequest $request, int $id): JsonResponse
    {
        $volunteer = $this->requireVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $assignment = VolunteerAssignment::find($id);
        if (!$assignment) {
            return $this->errorResponse('Assignment not found.', 404);
        }
        if ((int) $assignment->volunteer_id !== (int) $volunteer->volunteer_id) {
            return $this->errorResponse('You can only respond to your own assignments.', 403);
        }
        if (!in_array($assignment->status, ['assigned', 'accepted'], true)) {
            return $this->errorResponse("Cannot reject assignment in '{$assignment->status}' state.", 422);
        }

        $reason = (string) $request->input('rejection_reason');

        $updated = DB::transaction(function () use ($assignment, $volunteer, $request, $reason) {
            $assignment->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'responded_at' => now(),
            ]);

            $this->reservationService->releaseForAssignment(
                $assignment,
                $request->user(),
                "Volunteer rejected assignment ({$reason})"
            );

            $this->syncVolunteerAvailabilityAfterOutcome($volunteer);

            if ($assignment->emergency_request_id) {
                $alert = EmergencyRequest::find($assignment->emergency_request_id);
                if ($alert) {
                    $remainingActive = VolunteerAssignment::where('emergency_request_id', $alert->id)
                        ->where('assignment_type', 'emergency_request')
                        ->whereIn('status', self::ACTIVE_STATUSES)
                        ->orderBy('id')
                        ->first();

                    if ($remainingActive) {
                        $alert->update(['assigned_volunteer_id' => $remainingActive->volunteer_id]);
                        EmergencyRequestStatusHistory::create([
                            'emergency_request_id' => $alert->id,
                            'from_status' => $alert->status,
                            'to_status' => $alert->status,
                            'changed_by' => $request->user()->id,
                            'note' => "One team volunteer rejected ({$reason}); remaining responder active.",
                            'changed_at' => now(),
                        ]);
                    } else {
                        $alert->update(['assigned_volunteer_id' => null]);
                        $this->alertService->transitionStatus(
                            $alert,
                            'pending',
                            $request->user()->id,
                            "Volunteer rejected assignment: {$reason}"
                        );
                    }
                }
            }

            return $assignment->fresh(['emergencyRequest', 'shelter']);
        });

        return $this->successResponse($this->formatAssignment($updated), 'Assignment rejected.');
    }

    /**
     * Update assignment task status (accepted -> in_progress -> completed / cancelled).
     */
    public function updateStatus(UpdateAssignmentStatusRequest $request, int $id): JsonResponse
    {
        $volunteer = $this->requireVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $assignment = VolunteerAssignment::find($id);
        if (!$assignment) {
            return $this->errorResponse('Assignment not found.', 404);
        }
        if ((int) $assignment->volunteer_id !== (int) $volunteer->volunteer_id) {
            return $this->errorResponse('You can only update your own assignments.', 403);
        }

        $target = strtolower((string) $request->input('status'));
        $allowedMap = [
            'assigned' => ['cancelled'],
            'accepted' => ['in_progress', 'completed', 'cancelled'],
            'in_progress' => ['completed', 'cancelled'],
        ];

        $allowed = $allowedMap[$assignment->status] ?? [];
        if (!in_array($target, $allowed, true)) {
            return $this->errorResponse("Cannot move assignment from '{$assignment->status}' to '{$target}'.", 422);
        }

        $updated = DB::transaction(function () use ($assignment, $volunteer, $target, $request) {
            $assignmentUpdates = ['status' => $target];
            if ($target === 'completed') {
                $assignmentUpdates['completed_at'] = now();
            }
            $assignment->update($assignmentUpdates);

            if ($target === 'completed') {
                $this->reservationService->commitForAssignment(
                    $assignment,
                    $request->user(),
                    $request->input('note') ?? 'SOS duty completed'
                );
            } elseif ($target === 'cancelled') {
                $this->reservationService->releaseForAssignment(
                    $assignment,
                    $request->user(),
                    $request->input('note') ?? 'Assignment cancelled'
                );
            }

            if (in_array($target, ['completed', 'cancelled'], true)) {
                $this->syncVolunteerAvailabilityAfterOutcome($volunteer);
            }

            if ($assignment->emergency_request_id) {
                $alert = EmergencyRequest::find($assignment->emergency_request_id);
                if ($alert) {
                    if ($target === 'completed') {
                        $fulfillment = $this->dispatchService->computeAssistanceFulfillment($alert);
                        if ($fulfillment['all_categories_fulfilled']) {
                            $this->alertService->transitionStatus(
                                $alert,
                                'resolved',
                                $request->user()->id,
                                $request->input('note') ?? 'All required SOS volunteer duties completed.'
                            );
                        } else {
                            $catLabel = $assignment->assistance_category ?: 'duty';
                            $pendingList = $fulfillment['unfulfilled_categories'] !== []
                                ? implode(', ', $fulfillment['unfulfilled_categories'])
                                : 'remaining team members';
                            EmergencyRequestStatusHistory::create([
                                'emergency_request_id' => $alert->id,
                                'from_status' => $alert->status,
                                'to_status' => $alert->status,
                                'changed_by' => $request->user()->id,
                                'note' => "Completed {$catLabel} assignment; SOS remains open for {$pendingList}.",
                                'changed_at' => now(),
                            ]);
                        }
                    } elseif ($target === 'cancelled') {
                        $remainingActive = VolunteerAssignment::where('emergency_request_id', $alert->id)
                            ->where('assignment_type', 'emergency_request')
                            ->whereIn('status', self::ACTIVE_STATUSES)
                            ->orderBy('id')
                            ->first();
                        if ($remainingActive) {
                            $alert->update(['assigned_volunteer_id' => $remainingActive->volunteer_id]);
                        } else {
                            $alert->update(['assigned_volunteer_id' => null]);
                            $this->alertService->transitionStatus(
                                $alert,
                                'pending',
                                $request->user()->id,
                                $request->input('note') ?? 'Assignment cancelled.'
                            );
                        }
                    } else {
                        $this->alertService->transitionStatus(
                            $alert,
                            'in_progress',
                            $request->user()->id,
                            $request->input('note') ?? "Assignment moved to {$target}."
                        );
                    }
                }
            }

            return $assignment->fresh(['emergencyRequest', 'shelter']);
        });

        return $this->successResponse($this->formatAssignment($updated), 'Assignment status updated.');
    }

    /**
     * Authenticated volunteer starts duty on an assigned or accepted SOS assignment after navigating to the location.
     */
    public function startEmergencyDuty(Request $request, int $id): JsonResponse
    {
        $volunteer = $this->requireVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $assignment = VolunteerAssignment::with(['emergencyRequest', 'shelter'])->find($id);
        if (! $assignment) {
            return $this->errorResponse('Assignment not found.', 404);
        }
        if ((int) $assignment->volunteer_id !== (int) $volunteer->volunteer_id) {
            return $this->errorResponse('You can only start duty for your own assignments.', 403);
        }
        if ($assignment->status === 'in_progress') {
            return $this->successResponse(
                $this->formatAssignment($assignment),
                'Emergency duty already in progress.'
            );
        }
        if (! in_array($assignment->status, ['assigned', 'accepted'], true)) {
            return $this->errorResponse("Cannot start duty for assignment in '{$assignment->status}' state.", 422);
        }

        $note = $request->input('note');
        $updated = DB::transaction(function () use ($assignment, $volunteer, $request, $note) {
            $assignment->update([
                'status' => 'in_progress',
                'responded_at' => $assignment->responded_at ?? now(),
            ]);

            $trackingCode = $assignment->emergencyRequest?->request_number ?? ('Assignment #' . $assignment->id);
            $volunteer->update([
                'is_available' => false,
                'assignment_status' => 'in_progress',
                'current_activity' => 'On duty for ' . $trackingCode,
            ]);

            if ($assignment->emergency_request_id) {
                $alert = EmergencyRequest::find($assignment->emergency_request_id);
                if ($alert && strtolower((string) $alert->status) !== 'in_progress') {
                    $this->alertService->transitionStatus(
                        $alert,
                        'in_progress',
                        $request->user()->id,
                        is_string($note) && trim($note) !== '' ? trim($note) : 'Volunteer arrived and started emergency duty.'
                    );
                }
            }

            return $assignment->fresh(['emergencyRequest', 'shelter']);
        });

        return $this->successResponse($this->formatAssignment($updated), 'Emergency duty started.');
    }

    /**
     * Volunteer submits an activity completion / field report.
     */
    public function storeReport(StoreActivityReportRequest $request): JsonResponse
    {
        $volunteer = $this->requireVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $validated = $request->validated();
        if (!empty($validated['assignment_id'])) {
            $assignment = VolunteerAssignment::find((int) $validated['assignment_id']);
            if (!$assignment || (int) $assignment->volunteer_id !== (int) $volunteer->volunteer_id) {
                return $this->errorResponse('You can only submit reports for your own assignments.', 403);
            }
        }

        $report = VolunteerActivityReport::create([
            'volunteer_id' => $volunteer->volunteer_id,
            'assignment_id' => $validated['assignment_id'] ?? null,
            'emergency_request_id' => $validated['emergency_request_id'] ?? null,
            'shelter_id' => $validated['shelter_id'] ?? null,
            'summary' => $validated['summary'],
            'people_assisted' => (int) ($validated['people_assisted'] ?? 0),
            'resources_used' => $validated['resources_used'] ?? null,
            'reported_at' => now(),
        ]);

        $volunteer->update(['current_activity' => mb_substr($validated['summary'], 0, 255)]);

        return $this->successResponse([
            'id' => $report->id,
            'volunteer_id' => $report->volunteer_id,
            'assignment_id' => $report->assignment_id,
            'emergency_request_id' => $report->emergency_request_id,
            'shelter_id' => $report->shelter_id,
            'summary' => $report->summary,
            'people_assisted' => $report->people_assisted,
            'resources_used' => $report->resources_used,
            'reported_at' => $report->reported_at?->toIso8601String(),
        ], 'Volunteer activity report submitted.', 201);
    }

    private function requireVolunteer(Request $request): Volunteer|JsonResponse
    {
        $user = $request->user();
        $volunteer = $user ? $user->resolveVolunteer() : null;
        if (!$user || (!$user->isVolunteer() && !$volunteer)) {
            return $this->errorResponse('Volunteer access required.', 403);
        }
        if (!$volunteer) {
            return $this->errorResponse('Volunteer profile not found.', 404);
        }

        return $volunteer;
    }

    private function syncVolunteerAvailabilityAfterOutcome(Volunteer $volunteer): void
    {
        $activeEmergency = VolunteerAssignment::with('emergencyRequest')
            ->where('volunteer_id', $volunteer->volunteer_id)
            ->where('assignment_type', 'emergency_request')
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->orderByDesc('id')
            ->first();

        if ($activeEmergency) {
            $mappedStatus = match ($activeEmergency->status) {
                'in_progress' => 'in_progress',
                'accepted' => 'busy',
                default => 'assigned',
            };
            $volunteer->update([
                'is_available' => false,
                'assignment_status' => $mappedStatus,
            ]);

            return;
        }

        $volunteer->update([
            'is_available' => true,
            'assignment_status' => 'available',
            'current_activity' => null,
        ]);
    }

    private function formatAssignment(VolunteerAssignment $assignment): array
    {
        return $this->dispatchService->formatAssignment($assignment);
    }
}
