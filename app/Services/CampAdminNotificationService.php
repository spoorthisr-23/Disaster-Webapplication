<?php

namespace App\Services;

use App\Models\EmergencyRequest;
use App\Models\User;
use App\Notifications\NewSosCampNotification;

class CampAdminNotificationService
{
    /**
     * Notify all active Camp Admins assigned to the SOS request's shelter without creating duplicates.
     */
    public function notifyCampAdminsForNewSos(EmergencyRequest $alert): int
    {
        if (! $alert->shelter_id) {
            return 0;
        }

        $alert->loadMissing('shelter');

        $campAdmins = User::query()
            ->where('shelter_id', (int) $alert->shelter_id)
            ->whereIn('role', ['camp_head', 'camp_admin'])
            ->where(function ($q) {
                $q->where('is_active', true)->orWhereNull('is_active');
            })
            ->get();

        $sent = 0;

        foreach ($campAdmins as $admin) {
            if ($this->alreadyNotified($admin, (int) $alert->id)) {
                continue;
            }

            $admin->notify(new NewSosCampNotification($alert));
            $sent++;
        }

        return $sent;
    }

    /**
     * Format a Laravel DatabaseNotification cleanly for the Camp Admin portal.
     *
     * @return array<string, mixed>
     */
    public function formatNotification(object $notification): array
    {
        $data = is_array($notification->data) ? $notification->data : [];

        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'event' => $data['event'] ?? 'new_sos',
            'emergency_request_id' => $data['emergency_request_id'] ?? null,
            'tracking_code' => $data['tracking_code'] ?? null,
            'shelter_id' => $data['shelter_id'] ?? null,
            'camp_name' => $data['camp_name'] ?? null,
            'emergency_type' => $data['emergency_type'] ?? 'SOS',
            'description' => $data['description'] ?? null,
            'priority' => $data['priority'] ?? 'critical',
            'people_affected' => (int) ($data['people_affected'] ?? 1),
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'location_name' => $data['location_name'] ?? null,
            'required_resources' => $data['required_resources'] ?? [],
            'status' => $data['status'] ?? 'pending',
            'submitted_at' => $data['submitted_at'] ?? null,
            'read_at' => $notification->read_at?->toIso8601String(),
            'is_unread' => $notification->read_at === null,
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }

    private function alreadyNotified(User $admin, int $emergencyRequestId): bool
    {
        return $admin->notifications()
            ->where('type', NewSosCampNotification::class)
            ->get(['id', 'data'])
            ->contains(function ($notification) use ($emergencyRequestId) {
                $data = is_array($notification->data) ? $notification->data : [];

                return (int) ($data['emergency_request_id'] ?? 0) === $emergencyRequestId;
            });
    }
}
