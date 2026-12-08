<?php

namespace App\Notifications;

use App\Models\EmergencyRequest;
use Illuminate\Notifications\Notification;

class NewSosCampNotification extends Notification
{
    public function __construct(public readonly EmergencyRequest $alert)
    {
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Get the database representation of the new SOS notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->alert->loadMissing('shelter');

        return [
            'event' => 'new_sos',
            'emergency_request_id' => (int) $this->alert->id,
            'tracking_code' => $this->alert->request_number,
            'shelter_id' => $this->alert->shelter_id !== null ? (int) $this->alert->shelter_id : null,
            'camp_name' => $this->alert->shelter?->shelter_name,
            'emergency_type' => $this->alert->emergency_type ?? $this->alert->request_type ?? 'SOS',
            'description' => $this->alert->description,
            'priority' => $this->alert->priority ?? 'critical',
            'people_affected' => (int) ($this->alert->people_affected ?? 1),
            'latitude' => $this->alert->latitude !== null ? (float) $this->alert->latitude : null,
            'longitude' => $this->alert->longitude !== null ? (float) $this->alert->longitude : null,
            'location_name' => $this->alert->location_name,
            'required_resources' => $this->alert->required_resources ?? [],
            'status' => $this->alert->status,
            'submitted_at' => ($this->alert->received_at ?? $this->alert->created_at)?->toIso8601String(),
        ];
    }
}
