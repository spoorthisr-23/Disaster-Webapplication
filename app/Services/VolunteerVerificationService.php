<?php

namespace App\Services;

use App\Models\CampQrSession;
use App\Models\Shelter;
use App\Models\Volunteer;
use App\Models\VolunteerAttendance;
use App\Models\VolunteerAssignment;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class VolunteerVerificationService
{
    public const PIN_TTL_MINUTES = 15;
    public const MAX_PIN_ATTEMPTS = 5;
    public const LOCK_MINUTES = 15;
    public const CAMP_QR_TTL_SECONDS = 60;

    /**
     * Ensure every volunteer has a stable opaque cryptographic QR token (containing zero PII).
     */
    public function ensureQrToken(Volunteer $volunteer): string
    {
        if (!empty($volunteer->qr_token)) {
            return (string) $volunteer->qr_token;
        }

        $token = 'VQR-' . Str::random(32);
        $volunteer->update(['qr_token' => $token]);

        return $token;
    }

    /**
     * Generate a cryptographically random 6-digit PIN, store only its hash + expiry,
     * and invalidate any previous PIN.
     *
     * @return array{pin: string, expires_at: string, qr_token: string}
     */
    public function regeneratePin(Volunteer $volunteer): array
    {
        $qrToken = $this->ensureQrToken($volunteer);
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
            'qr_token' => $qrToken,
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
                'camp_qr' => 'Verified via Dynamic Camp QR',
                'qr' => 'Verified via Volunteer QR',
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

    /**
     * Generate a cryptographically random 60-second dynamic Camp QR session.
     * Stores only the SHA-256 hash in the database; returns plaintext token once to Camp Admin.
     */
    public function generateDynamicCampQr(Shelter $camp, int $createdByUserId): array
    {
        $plainToken = 'CQR-' . bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $now = now();
        $expiresAt = $now->copy()->addSeconds(self::CAMP_QR_TTL_SECONDS);

        DB::transaction(function () use ($camp, $createdByUserId, $tokenHash, $now, $expiresAt) {
            CampQrSession::where('shelter_id', $camp->shelter_id)
                ->whereNull('revoked_at')
                ->where('expires_at', '>', $now)
                ->update(['revoked_at' => $now]);

            CampQrSession::create([
                'shelter_id' => $camp->shelter_id,
                'created_by_user_id' => $createdByUserId,
                'token_hash' => $tokenHash,
                'expires_at' => $expiresAt,
            ]);
        });

        return [
            'qr_token' => $plainToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'ttl_seconds' => self::CAMP_QR_TTL_SECONDS,
            'server_time' => $now->toIso8601String(),
            'camp' => $this->formatCampSummary($camp),
        ];
    }

    /**
     * Validate a scanned dynamic Camp QR token for an authenticated volunteer without checking in yet.
     */
    public function validateDynamicCampQrForVolunteer(Volunteer $volunteer, string $plainToken): array
    {
        $resolved = $this->resolveAndAuthorizeCampQr($volunteer, $plainToken, false);
        if (! $resolved['ok']) {
            return $resolved;
        }

        /** @var CampQrSession $session */
        $session = $resolved['session'];
        /** @var Shelter $camp */
        $camp = $resolved['camp'];
        $volunteer->loadMissing('organization');

        return [
            'ok' => true,
            'status' => 200,
            'camp' => $this->formatCampSummary($camp),
            'expires_at' => $session->expires_at->toIso8601String(),
            'remaining_seconds' => max(0, (int) now()->diffInSeconds($session->expires_at, false)),
            'volunteer' => [
                'volunteer_id' => $volunteer->volunteer_id,
                'volunteer_code' => $volunteer->volunteer_code ?? ('VOL-' . $volunteer->volunteer_id),
                'name' => $volunteer->name,
                'organization_name' => $volunteer->organization?->name,
            ],
        ];
    }

    /**
     * Atomically validate and record a volunteer check-in using a dynamic 60-second Camp QR token.
     */
    public function confirmDynamicCampQrCheckIn(Volunteer $volunteer, string $plainToken, bool $startDutyImmediately = false): array
    {
        try {
            return DB::transaction(function () use ($volunteer, $plainToken, $startDutyImmediately) {
                $resolved = $this->resolveAndAuthorizeCampQr($volunteer, $plainToken, true);
                if (! $resolved['ok']) {
                    return $resolved;
                }

                /** @var CampQrSession $session */
                $session = $resolved['session'];
                /** @var Shelter $camp */
                $camp = $resolved['camp'];

                $now = now();
                $attendance = VolunteerAttendance::create([
                    'volunteer_id' => $volunteer->volunteer_id,
                    'shelter_id' => $camp->shelter_id,
                    'camp_qr_session_id' => $session->id,
                    'verified_by_user_id' => $session->created_by_user_id,
                    'verification_method' => 'camp_qr',
                    'status' => $startDutyImmediately ? 'on_duty' : 'checked_in',
                    'check_in_at' => $now,
                    'duty_started_at' => $startDutyImmediately ? $now : null,
                    'notes' => $startDutyImmediately
                        ? 'Checked in and started duty via dynamic 60-second camp QR.'
                        : 'Checked in via dynamic 60-second camp QR.',
                ]);

                return [
                    'ok' => true,
                    'status' => 201,
                    'attendance' => $this->formatAttendance($attendance),
                    'camp' => $this->formatCampSummary($camp),
                ];
            });
        } catch (QueryException) {
            return [
                'ok' => false,
                'status' => 409,
                'message' => 'This camp QR code has already been used by your account.',
            ];
        }
    }

    /**
     * Resolve, validate expiry/revocation/authorization, and check duplicate/single-use guards.
     */
    private function resolveAndAuthorizeCampQr(Volunteer $volunteer, string $plainToken, bool $lockForWrite): array
    {
        $normalized = trim($plainToken);
        if (! str_starts_with($normalized, 'CQR-') || strlen($normalized) < 20) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Invalid camp QR token format.',
            ];
        }

        $query = CampQrSession::with('shelter.organization')
            ->where('token_hash', hash('sha256', $normalized));

        if ($lockForWrite) {
            $query->lockForUpdate();
        }

        $session = $query->first();
        if (! $session) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Invalid or unrecognized camp QR code.',
            ];
        }

        if ($session->revoked_at !== null) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'This camp QR code has been replaced. Please scan the latest QR displayed at the camp.',
            ];
        }

        if ($session->expires_at->isPast() || now()->greaterThanOrEqualTo($session->expires_at)) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'This camp QR code has expired (60-second limit). Please scan the newly refreshed QR code.',
            ];
        }

        $camp = $session->shelter;
        if (! $camp) {
            return [
                'ok' => false,
                'status' => 404,
                'message' => 'Associated relief camp was not found.',
            ];
        }

        if (! $this->isVolunteerAuthorizedForCamp($volunteer, $camp)) {
            return [
                'ok' => false,
                'status' => 403,
                'message' => 'You are not assigned or authorized for this relief camp.',
            ];
        }

        $sessionUseQuery = VolunteerAttendance::where('camp_qr_session_id', $session->id)
            ->where('volunteer_id', $volunteer->volunteer_id);

        if ($lockForWrite) {
            $sessionUseQuery->lockForUpdate();
        }

        if ($sessionUseQuery->exists()) {
            return [
                'ok' => false,
                'status' => 409,
                'message' => 'You have already checked in using this camp QR session.',
            ];
        }

        $activeQuery = VolunteerAttendance::where('volunteer_id', $volunteer->volunteer_id)
            ->whereIn('status', ['checked_in', 'on_duty']);

        if ($lockForWrite) {
            $activeQuery->lockForUpdate();
        }

        if ($activeQuery->exists()) {
            return [
                'ok' => false,
                'status' => 409,
                'message' => 'You already have an active camp check-in. Please check out before checking in again.',
            ];
        }

        return [
            'ok' => true,
            'session' => $session,
            'camp' => $camp,
        ];
    }

    private function formatCampSummary(Shelter $camp): array
    {
        $camp->loadMissing('organization');

        return [
            'shelter_id' => $camp->shelter_id,
            'shelter_name' => $camp->shelter_name,
            'area' => $camp->area,
            'address' => $camp->address,
            'status' => $camp->status,
            'organization_name' => $camp->organization?->name,
        ];
    }
}
