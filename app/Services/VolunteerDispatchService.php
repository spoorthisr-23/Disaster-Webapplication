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

    public function __construct(private readonly EmergencyAlertService $alertService)
    {
    }

    /**
     * Atomically assign a volunteer to an emergency SOS request and notify the volunteer with location details.
     *
     * @throws \RuntimeException when the volunteer or emergency request already has an active assignment (409).
     */
    public function assignVolunteerToEmergency(
        Volunteer $volunteer,
        EmergencyRequest $alert,
        User $assignedBy,
        ?string $notes = null,
        ?Shelter $camp = null
    ): VolunteerAssignment {
        $volunteerBusy = VolunteerAssignment::where('volunteer_id', $volunteer->volunteer_id)
            ->where('assignment_type', 'emergency_request')
            ->whereIn('status', self::ACTIVE_RESCUE_STATUSES)
            ->exists();

        $requestBusy = VolunteerAssignment::where('emergency_request_id', $alert->id)
            ->whereIn('status', self::ACTIVE_RESCUE_STATUSES)
            ->exists();

        if ($volunteerBusy || $requestBusy) {
            throw new \RuntimeException('Conflict: either the volunteer or emergency request already has an active assignment.');
        }

        $alert->loadMissing('shelter');
        $resolvedCamp = $camp ?? $alert->shelter;

        /** @var VolunteerAssignment $assignment */
        $assignment = DB::transaction(function () use ($volunteer, $alert, $assignedBy, $notes, $resolvedCamp) {
            $assignment = VolunteerAssignment::create([
                'volunteer_id' => $volunteer->volunteer_id,
                'emergency_request_id' => $alert->id,
                'shelter_id' => $resolvedCamp?->shelter_id,
                'assigned_by' => $assignedBy->id,
                'assignment_type' => 'emergency_request',
                'status' => 'assigned',
                'notes' => $notes,
                'assigned_at' => now(),
            ]);

            $alert->update([
                'assigned_volunteer_id' => $volunteer->volunteer_id,
                'organization_id' => $alert->organization_id ?? $volunteer->organization_id,
            ]);

            if (in_array(strtolower((string) $alert->status), ['submitted', 'pending', 'pending_approval', 'processing'], true)) {
                $this->alertService->transitionStatus(
                    $alert,
                    'assigned',
                    $assignedBy->id,
                    'Assigned to volunteer ' . ($volunteer->name ?: ($volunteer->volunteer_code ?? '#' . $volunteer->volunteer_id)) . '.'
                );
            }

            $volunteer->update([
                'is_available' => false,
                'assignment_status' => 'assigned',
                'current_activity' => 'Assigned to ' . $alert->request_number,
            ]);

            return $assignment->fresh(['volunteer.user', 'emergencyRequest.shelter', 'shelter']);
        });

        $this->notifyVolunteerForDuty($volunteer, $assignment, $alert->fresh(['shelter']), $resolvedCamp, $assignedBy->name);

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
}
