<?php

namespace App\Services;

use App\Models\Shelter;
use App\Models\Volunteer;
use App\Models\VolunteerAttendance;
use App\Models\VolunteerAssignment;
use Illuminate\Support\Facades\Hash;

class VolunteerVerificationService
{
    public const PIN_TTL_MINUTES = 15;
    public const MAX_PIN_ATTEMPTS = 5;
    public const LOCK_MINUTES = 15;

    /**
     * Generate a cryptographically random 6-digit PIN, store only its hash + expiry,
     * and invalidate any previous PIN.
     *
     * @return array{pin: string, expires_at: string}
     */
    public function regeneratePin(Volunteer $volunteer): array
    {
        $pin = (string) random_int(100000, 999999);
        $expiresAt = now()->addMinutes(self::PIN_TTL_MINUTES);

        $volunteer->update([
            'pin_hash' => Hash::make($pin),
            'pin_expires_at' => $expiresAt,
            'pin_attempts' => 0,
            'pin_locked_until' => null,
        ]);

        return [
            'pin' => $pin,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * Determine whether the volunteer is authorized for the given relief camp.
     */
    public function isVolunteerAuthorizedForCamp(Volunteer $volunteer, Shelter $camp): bool
    {
        if ((int) $volunteer->shelter_id === (int) $camp->shelter_id) {
            return true;
        }

        $assignedToCamp = VolunteerAssignment::where('volunteer_id', $volunteer->volunteer_id)
            ->where('shelter_id', $camp->shelter_id)
            ->whereIn('status', ['assigned', 'accepted', 'in_progress'])
            ->exists();

        if ($assignedToCamp) {
            return true;
        }

        return $camp->organization_id !== null
            && $volunteer->organization_id !== null
            && (int) $volunteer->organization_id === (int) $camp->organization_id;
    }

    /**
     * Format a VolunteerAttendance record cleanly for both Camp Admin and Volunteer dashboards.
     */
    public function formatAttendance(VolunteerAttendance $attendance): array
    {
        $attendance->loadMissing(['volunteer.organization', 'shelter']);
        $isComplete = $attendance->check_out_at !== null && $attendance->duty_duration_minutes !== null;
        $elapsedAnchor = $attendance->duty_started_at ?? $attendance->check_in_at;
        $elapsedMinutes = $isComplete
            ? (int) $attendance->duty_duration_minutes
            : ($elapsedAnchor ? max(0, (int) $elapsedAnchor->diffInMinutes(now())) : 0);

        return [
            'id' => $attendance->id,
            'volunteer_id' => $attendance->volunteer_id,
            'volunteer_code' => $attendance->volunteer?->volunteer_code ?? ('VOL-' . $attendance->volunteer_id),
            'volunteer_name' => $attendance->volunteer?->name,
            'organization_name' => $attendance->volunteer?->organization?->name ?? 'Unassigned',
            'skills' => $attendance->volunteer?->skills,
            'assignment_status' => $attendance->volunteer?->assignment_status,
            'is_available' => (bool) ($attendance->volunteer?->is_available ?? false),
            'shelter_id' => $attendance->shelter_id,
            'camp_name' => $attendance->shelter?->shelter_name ?? ('Camp #' . $attendance->shelter_id),
            'camp_area' => $attendance->shelter?->area,
            'verification_method' => $attendance->verification_method,
            'verification_label' => match ($attendance->verification_method) {
                'pin' => 'Verified via 6-Digit PIN',
                default => 'Verified',
            },
            'status' => $attendance->status,
            'status_label' => match ($attendance->status) {
                'checked_in' => 'Checked In',
                'on_duty' => 'On Duty',
                'checked_out' => 'Checked Out',
                default => ucfirst((string) $attendance->status),
            },
            'attendance_date' => $attendance->check_in_at?->toDateString(),
            'check_in_at' => $attendance->check_in_at?->toIso8601String(),
            'duty_started_at' => $attendance->duty_started_at?->toIso8601String(),
            'check_out_at' => $attendance->check_out_at?->toIso8601String(),
            'elapsed_minutes' => $elapsedMinutes,
            'elapsed_formatted' => $this->formatDuration($elapsedMinutes),
            'duty_duration_minutes' => $isComplete ? (int) $attendance->duty_duration_minutes : null,
            'duty_duration_formatted' => $isComplete
                ? $this->formatDuration((int) $attendance->duty_duration_minutes)
                : 'Shift in progress',
            'notes' => $attendance->notes,
        ];
    }

    /**
     * Transition a checked-in attendance record to active on-duty status.
     */
    public function startDutyForAttendance(VolunteerAttendance $attendance): VolunteerAttendance
    {
        $attendance->update([
            'status' => 'on_duty',
            'duty_started_at' => $attendance->duty_started_at ?? now(),
        ]);

        return $attendance->fresh(['volunteer.organization', 'shelter']);
    }

    /**
     * Complete an active attendance record and compute total duty duration cleanly.
     */
    public function checkOutAttendance(VolunteerAttendance $attendance): VolunteerAttendance
    {
        $checkOutAt = now();
        $dutyAnchor = $attendance->duty_started_at ?? $attendance->check_in_at;
        $durationMinutes = $dutyAnchor ? max(0, (int) $dutyAnchor->diffInMinutes($checkOutAt)) : 0;

        $attendance->update([
            'status' => 'checked_out',
            'check_out_at' => $checkOutAt,
            'duty_duration_minutes' => $durationMinutes,
        ]);

        return $attendance->fresh(['volunteer.organization', 'shelter']);
    }

    public function formatDuration(int $minutes): string
    {
        $hrs = intdiv($minutes, 60);
        $mins = $minutes % 60;

        if ($hrs > 0 && $mins > 0) {
            return "{$hrs}h {$mins}m";
        }
        if ($hrs > 0) {
            return "{$hrs}h 0m";
        }

        return "{$mins}m";
    }
}
