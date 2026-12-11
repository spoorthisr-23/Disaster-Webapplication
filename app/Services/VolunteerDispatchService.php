<?php

namespace App\Services;

use App\Models\EmergencyRequest;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerAssignment;
use App\Notifications\VolunteerDutyAssignedNotification;
use Illuminate\Support\Facades\DB;

class VolunteerDispatchService
{
    private const ACTIVE_RESCUE_STATUSES = ['assigned', 'accepted', 'in_progress'];

    private const TERMINAL_SOS_STATUSES = ['resolved', 'completed', 'cancelled', 'rejected'];

    private const BUSY_VOLUNTEER_STATUSES = ['assigned', 'accepted', 'in_progress', 'busy', 'offline', 'unavailable'];

    public function __construct(private readonly EmergencyAlertService $alertService)
    {
    }

    /**
     * Atomically assign a volunteer to an emergency SOS request and notify the volunteer with location details.
     *
     * @throws \InvalidArgumentException when the SOS request is in a terminal state (422).
     * @throws \RuntimeException when the volunteer or emergency request already has an active assignment (409).
     */
    public function assignVolunteerToEmergency(
        Volunteer $volunteer,
        EmergencyRequest $alert,
        User $assignedBy,
        ?string $notes = null,
        ?Shelter $camp = null
    ): VolunteerAssignment {
        $alertStatus = strtolower(trim((string) $alert->status));
        if (in_array($alertStatus, self::TERMINAL_SOS_STATUSES, true)) {
            throw new \InvalidArgumentException("Cannot assign a volunteer to an SOS request with status '{$alertStatus}'.");
        }

        $alert->loadMissing('shelter');
        $resolvedCamp = $camp ?? $alert->shelter;

        /** @var VolunteerAssignment $assignment */
        $assignment = DB::transaction(function () use ($volunteer, $alert, $assignedBy, $notes, $resolvedCamp) {
            $lockedVolunteer = Volunteer::where('volunteer_id', $volunteer->volunteer_id)->lockForUpdate()->firstOrFail();
            $lockedAlert = EmergencyRequest::where('id', $alert->id)->lockForUpdate()->firstOrFail();

            $lockedAlertStatus = strtolower(trim((string) $lockedAlert->status));
            if (in_array($lockedAlertStatus, self::TERMINAL_SOS_STATUSES, true)) {
                throw new \InvalidArgumentException("Cannot assign a volunteer to an SOS request with status '{$lockedAlertStatus}'.");
            }

            $volunteerBusy = VolunteerAssignment::where('volunteer_id', $lockedVolunteer->volunteer_id)
                ->where('assignment_type', 'emergency_request')
                ->whereIn('status', self::ACTIVE_RESCUE_STATUSES)
                ->exists();

            $volStatus = strtolower(trim((string) ($lockedVolunteer->assignment_status ?? 'available')));
            if ($volunteerBusy || ! (bool) $lockedVolunteer->is_available || in_array($volStatus, self::BUSY_VOLUNTEER_STATUSES, true)) {
                throw new \RuntimeException('Conflict: the selected volunteer already has an active assignment or is unavailable.');
            }

            $requestBusy = VolunteerAssignment::where('emergency_request_id', $lockedAlert->id)
                ->where('assignment_type', 'emergency_request')
                ->whereIn('status', self::ACTIVE_RESCUE_STATUSES)
                ->exists();

            if ($requestBusy) {
                throw new \RuntimeException('Conflict: this emergency request already has an active volunteer assignment.');
            }

            $assignment = VolunteerAssignment::create([
                'volunteer_id' => $lockedVolunteer->volunteer_id,
                'emergency_request_id' => $lockedAlert->id,
                'shelter_id' => $resolvedCamp?->shelter_id,
                'assigned_by' => $assignedBy->id,
                'assignment_type' => 'emergency_request',
                'status' => 'assigned',
                'notes' => $notes,
                'assigned_at' => now(),
            ]);

            $lockedAlert->update([
                'assigned_volunteer_id' => $lockedVolunteer->volunteer_id,
                'organization_id' => $lockedAlert->organization_id ?? $lockedVolunteer->organization_id,
            ]);

            if (in_array($lockedAlertStatus, ['submitted', 'pending', 'pending_approval', 'processing'], true)) {
                $this->alertService->transitionStatus(
                    $lockedAlert,
                    'assigned',
                    $assignedBy->id,
                    'Assigned to volunteer ' . ($lockedVolunteer->name ?: ($lockedVolunteer->volunteer_code ?? '#' . $lockedVolunteer->volunteer_id)) . '.'
                );
            }

            $lockedVolunteer->update([
                'is_available' => false,
                'assignment_status' => 'assigned',
                'current_activity' => 'Assigned to ' . $lockedAlert->request_number,
            ]);

            return $assignment->fresh(['volunteer.user', 'emergencyRequest.shelter', 'shelter', 'assignedByUser']);
        });

        $this->notifyVolunteerForDuty(
            $volunteer->fresh(['user']),
            $assignment,
            $alert->fresh(['shelter']),
            $resolvedCamp,
            $assignedBy->name
        );

        return $assignment;
    }

    public function notifyVolunteerForDuty(
        Volunteer $volunteer,
        VolunteerAssignment $assignment,
        EmergencyRequest $alert,
        ?Shelter $camp,
        ?string $assignedByName = null
    ): void {
        $volunteer->loadMissing('user');
        $volunteerUser = $volunteer->user;

        if (! $volunteerUser && $volunteer->volunteer_id) {
            $volunteerUser = User::where('volunteer_id', $volunteer->volunteer_id)->first();
        }

        if (! $volunteerUser || $volunteerUser->is_active === false) {
            return;
        }

        $volunteerUser->notify(new VolunteerDutyAssignedNotification(
            $assignment,
            $alert,
            $camp,
            $assignedByName
        ));
    }

    /**
     * Format a VolunteerDutyAssignedNotification row consistently for volunteer mobile/API clients.
     *
     * @return array<string, mixed>
     */
    public function formatNotification(object $notification): array
    {
        $data = is_array($notification->data) ? $notification->data : [];

        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'event' => $data['event'] ?? 'volunteer_duty_assigned',
            'assignment_id' => $data['assignment_id'] ?? null,
            'emergency_request_id' => $data['emergency_request_id'] ?? null,
            'tracking_code' => $data['tracking_code'] ?? null,
            'emergency_type' => $data['emergency_type'] ?? 'SOS',
            'priority' => $data['priority'] ?? 'critical',
            'description' => $data['description'] ?? null,
            'people_affected' => (int) ($data['people_affected'] ?? 1),
            'required_resources' => $data['required_resources'] ?? [],
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'location_name' => $data['location_name'] ?? null,
            'navigation_url' => $data['navigation_url'] ?? null,
            'shelter_id' => $data['shelter_id'] ?? null,
            'camp_name' => $data['camp_name'] ?? null,
            'notes' => $data['notes'] ?? null,
            'status' => $data['status'] ?? 'assigned',
            'assigned_by_name' => $data['assigned_by_name'] ?? null,
            'assigned_at' => $data['assigned_at'] ?? null,
            'read_at' => $notification->read_at?->toIso8601String(),
            'is_unread' => $notification->read_at === null,
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }

    /**
     * Format a VolunteerAssignment record consistently for volunteer dashboard, list, and status endpoints.
     *
     * @return array<string, mixed>
     */
    public function formatAssignment(VolunteerAssignment $assignment): array
    {
        return [
            'id' => $assignment->id,
            'volunteer_id' => $assignment->volunteer_id,
            'assignment_type' => $assignment->assignment_type,
            'status' => $assignment->status,
            'notes' => $assignment->notes,
            'rejection_reason' => $assignment->rejection_reason,
            'assigned_at' => $assignment->assigned_at?->toIso8601String(),
            'responded_at' => $assignment->responded_at?->toIso8601String(),
            'completed_at' => $assignment->completed_at?->toIso8601String(),
            'emergency_request' => $assignment->emergencyRequest ? [
                'id' => $assignment->emergencyRequest->id,
                'tracking_code' => $assignment->emergencyRequest->request_number,
                'emergency_type' => $assignment->emergencyRequest->emergency_type ?? $assignment->emergencyRequest->request_type,
                'alert_type' => $assignment->emergencyRequest->request_type,
                'priority' => $assignment->emergencyRequest->priority,
                'description' => $assignment->emergencyRequest->description,
                'people_affected' => (int) ($assignment->emergencyRequest->people_affected ?? 1),
                'required_resources' => $assignment->emergencyRequest->required_resources ?? [],
                'location_name' => $assignment->emergencyRequest->location_name,
                'shelter_id' => $assignment->emergencyRequest->shelter_id,
                'status' => $assignment->emergencyRequest->status,
                'latitude' => $assignment->emergencyRequest->latitude !== null ? (float) $assignment->emergencyRequest->latitude : null,
                'longitude' => $assignment->emergencyRequest->longitude !== null ? (float) $assignment->emergencyRequest->longitude : null,
                'navigation_url' => ($assignment->emergencyRequest->latitude !== null && $assignment->emergencyRequest->longitude !== null)
                    ? sprintf('https://www.google.com/maps/dir/?api=1&destination=%s,%s', (float) $assignment->emergencyRequest->latitude, (float) $assignment->emergencyRequest->longitude)
                    : null,
            ] : null,
            'shelter' => $assignment->shelter ? [
                'shelter_id' => $assignment->shelter->shelter_id,
                'shelter_name' => $assignment->shelter->shelter_name,
                'camp_type' => $assignment->shelter->camp_type ?? 'shelter',
                'area' => $assignment->shelter->area,
                'status' => $assignment->shelter->status,
            ] : null,
        ];
    }
}
