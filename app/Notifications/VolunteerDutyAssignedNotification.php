<?php

namespace App\Notifications;

use App\Models\EmergencyRequest;
use App\Models\Shelter;
use App\Models\VolunteerAssignment;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class VolunteerDutyAssignedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly VolunteerAssignment $assignment,
        private readonly EmergencyRequest $alert,
        private readonly ?Shelter $camp,
        private readonly ?string $assignedByName = null,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $lat = $this->alert->latitude !== null ? (float) $this->alert->latitude : null;
        $lng = $this->alert->longitude !== null ? (float) $this->alert->longitude : null;
        $navigationUrl = ($lat !== null && $lng !== null)
            ? sprintf('https://www.google.com/maps/dir/?api=1&destination=%s,%s', $lat, $lng)
            : null;

        return [
            'event' => 'volunteer_duty_assigned',
            'assignment_id' => $this->assignment->id,
            'emergency_request_id' => $this->alert->id,
            'tracking_code' => $this->alert->request_number,
            'emergency_type' => $this->alert->emergency_type ?? $this->alert->request_type ?? 'SOS',
            'priority' => $this->alert->priority ?? 'critical',
            'description' => $this->alert->description,
            'people_affected' => (int) ($this->alert->people_affected ?? 1),
            'required_resources' => $this->alert->required_resources ?? [],
            'latitude' => $lat,
            'longitude' => $lng,
            'location_name' => $this->alert->location_name,
            'navigation_url' => $navigationUrl,
            'shelter_id' => $this->camp?->shelter_id ?? $this->alert->shelter_id,
            'camp_name' => $this->camp?->shelter_name,
            'assistance_category' => $this->assignment->assistance_category,
            'notes' => $this->assignment->notes,
            'status' => $this->assignment->status,
            'assigned_by_name' => $this->assignedByName ?? 'Camp Admin',
            'assigned_at' => ($this->assignment->assigned_at ?? $this->assignment->created_at ?? now())->toIso8601String(),
        ];
    }
}
