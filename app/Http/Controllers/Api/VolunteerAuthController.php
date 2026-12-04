<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Volunteer\UpdateVolunteerAvailabilityRequest;
use App\Http\Requests\Volunteer\UpdateVolunteerLocationRequest;
use App\Http\Requests\Volunteer\UpdateVolunteerProfileRequest;
use App\Http\Requests\Volunteer\VolunteerForgotPasswordRequest;
use App\Http\Requests\Volunteer\VolunteerLoginRequest;
use App\Http\Requests\Volunteer\VolunteerRegisterRequest;
use App\Http\Requests\Volunteer\VolunteerResetPasswordRequest;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerAttendance;
use App\Models\VolunteerAssignment;
use App\Models\VolunteerTask;
use App\Services\VolunteerVerificationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class VolunteerAuthController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly VolunteerVerificationService $verificationService)
    {
    }

    /**
     * Register a new volunteer user + linked volunteer profile and issue a Sanctum token.
     */
    public function register(VolunteerRegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        [$user, $volunteer] = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => strtolower($validated['email']),
                'password' => $validated['password'],
                'role' => 'volunteer',
                'organization_id' => $validated['organization_id'] ?? null,
            ]);

            $volunteer = Volunteer::create([
                'user_id' => $user->id,
                'name' => $validated['name'],
                'phone' => $validated['phone'],
                'skills' => $validated['skills'] ?? 'General Relief',
                'experience_years' => (int) ($validated['experience_years'] ?? 0),
                'assigned_area' => $validated['assigned_area'] ?? null,
                'organization_id' => $validated['organization_id'] ?? null,
                'is_available' => true,
                'assignment_status' => 'available',
                'created_at' => now(),
            ]);

            $volunteerCode = sprintf('VOL-%s-%04d', now()->format('Y'), $volunteer->volunteer_id);
            $volunteer->update(['volunteer_code' => $volunteerCode]);
            $user->update(['volunteer_id' => $volunteer->volunteer_id]);

            return [$user->fresh(), $volunteer->fresh(['organization', 'shelter'])];
        });

        $token = $user->createToken('volunteer-android')->plainTextToken;

        return $this->successResponse([
            'token' => $token,
            'token_type' => 'Bearer',
            'volunteer' => $this->formatVolunteerPayload($user, $volunteer),
        ], 'Volunteer registered successfully.', 201);
    }

    /**
     * Authenticate a volunteer by email, volunteer_code (e.g. VOL-2026-0001), or numeric volunteer_id.
     */
    public function login(VolunteerLoginRequest $request): JsonResponse
    {
        $identifier = trim((string) ($request->input('identifier') ?? $request->input('email')));
        $user = $this->findVolunteerAccountByIdentifier($identifier);

        if (!$user || !Hash::check((string) $request->input('password'), $user->password)) {
            return $this->errorResponse('Invalid email/Volunteer ID or password.', 401);
        }

        if ($user->is_active === false) {
            return $this->errorResponse('This volunteer account has been deactivated. Contact an administrator.', 403);
        }

        if (!$user->isVolunteer() && !$user->volunteer) {
            return $this->errorResponse('This account is not registered as a volunteer.', 403);
        }

        $volunteer = $user->resolveVolunteer();
        if (!$volunteer) {
            return $this->errorResponse('Volunteer profile not found for this account.', 404);
        }

        $volunteer->load(['organization', 'shelter']);
        $this->verificationService->ensureQrToken($volunteer);
        $token = $user->createToken('volunteer-android')->plainTextToken;

        return $this->successResponse([
            'token' => $token,
            'token_type' => 'Bearer',
            'volunteer' => $this->formatVolunteerPayload($user, $volunteer),
        ], 'Login successful.');
    }

    /**
     * Generate a 6-digit password reset OTP backed by password_reset_tokens.
     */
    public function forgotPassword(VolunteerForgotPasswordRequest $request): JsonResponse
    {
        $identifier = trim((string) ($request->input('identifier') ?? $request->input('email')));
        $user = $this->findVolunteerAccountByIdentifier($identifier);
        $debugOtp = null;

        if ($user && ($user->isVolunteer() || $user->volunteer)) {
            $otp = (string) random_int(100000, 999999);

            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email],
                [
                    'token' => Hash::make($otp),
                    'created_at' => now(),
                ]
            );

            try {
                Mail::raw(
                    "Your Disaster Management volunteer password reset code is: {$otp}. It expires in 15 minutes.",
                    function ($message) use ($user) {
                        $message->to($user->email)
                            ->subject('Volunteer Password Reset Code');
                    }
                );
            } catch (\Throwable $e) {
                Log::warning('Volunteer password reset mail dispatch failed.', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }

            if (app()->environment(['local', 'testing']) && in_array(config('mail.default'), ['log', 'array'], true)) {
                $debugOtp = $otp;
            }
        }

        $payload = ['expires_in_minutes' => 15];
        if ($debugOtp !== null) {
            $payload['debug_otp'] = $debugOtp;
        }

        return $this->successResponse(
            $payload,
            'If a matching volunteer account exists, a 6-digit password reset code has been issued.'
        );
    }

    /**
     * Verify a 6-digit reset OTP and update the volunteer password.
     */
    public function resetPassword(VolunteerResetPasswordRequest $request): JsonResponse
    {
        $identifier = trim((string) ($request->input('identifier') ?? $request->input('email')));
        $user = $this->findVolunteerAccountByIdentifier($identifier);

        if (!$user) {
            return $this->errorResponse('Invalid or expired password reset code.', 422, [
                'otp' => ['Invalid or expired password reset code.'],
            ]);
        }

        $record = DB::table('password_reset_tokens')->where('email', $user->email)->first();
        if (!$record || !Hash::check((string) $request->input('otp'), (string) $record->token)) {
            return $this->errorResponse('Invalid or expired password reset code.', 422, [
                'otp' => ['Invalid or expired password reset code.'],
            ]);
        }

        $createdAt = $record->created_at ? Carbon::parse($record->created_at) : null;
        if (!$createdAt || $createdAt->lt(now()->subMinutes(15))) {
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            return $this->errorResponse('Password reset code has expired.', 422, [
                'otp' => ['Password reset code has expired.'],
            ]);
        }

        DB::transaction(function () use ($user, $request) {
            $user->update(['password' => $request->input('password')]);
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->tokens()->delete();
        });

        return $this->successResponse(null, 'Password has been reset successfully. Please log in again.');
    }

    /**
     * Revoke the current Sanctum token for the authenticated volunteer.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return $this->successResponse(null, 'Logged out successfully.');
    }

    /**
     * Return the authenticated volunteer's profile.
     */
    public function profile(Request $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        return $this->successResponse(
            $this->formatVolunteerPayload($request->user(), $volunteer->load(['organization', 'shelter'])),
            'Volunteer profile retrieved.'
        );
    }

    /**
     * Update volunteer contact details, skills, experience, or preferred area.
     */
    public function updateProfile(UpdateVolunteerProfileRequest $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $validated = $request->validated();

        DB::transaction(function () use ($request, $volunteer, $validated) {
            if (array_key_exists('name', $validated)) {
                $request->user()->update(['name' => $validated['name']]);
            }

            $volunteerUpdates = array_intersect_key($validated, array_flip([
                'name',
                'phone',
                'skills',
                'experience_years',
                'assigned_area',
            ]));

            if ($volunteerUpdates !== []) {
                $volunteer->update($volunteerUpdates);
            }
        });

        return $this->successResponse(
            $this->formatVolunteerPayload($request->user()->fresh(), $volunteer->fresh(['organization', 'shelter'])),
            'Volunteer profile updated.'
        );
    }

    /**
     * Update volunteer availability status.
     */
    public function updateAvailability(UpdateVolunteerAvailabilityRequest $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $validated = $request->validated();
        $isAvailable = (bool) $validated['is_available'];
        $status = $validated['assignment_status'] ?? ($isAvailable ? 'available' : 'offline');

        $volunteer->update([
            'is_available' => $isAvailable,
            'assignment_status' => $status,
            'current_activity' => $validated['current_activity'] ?? $volunteer->current_activity,
        ]);

        return $this->successResponse(
            $this->formatVolunteerPayload($request->user(), $volunteer->fresh(['organization', 'shelter'])),
            'Volunteer availability updated.'
        );
    }

    /**
     * Voluntarily share or clear the authenticated volunteer's GPS coordinates.
     */
    public function updateLocation(UpdateVolunteerLocationRequest $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        if ($request->boolean('clear')) {
            $volunteer->update([
                'current_latitude' => null,
                'current_longitude' => null,
                'location_shared_at' => null,
            ]);

            return $this->successResponse(
                $this->formatVolunteerPayload($request->user(), $volunteer->fresh(['organization', 'shelter'])),
                'Volunteer location cleared.'
            );
        }

        $volunteer->update([
            'current_latitude' => $request->input('latitude'),
            'current_longitude' => $request->input('longitude'),
            'location_shared_at' => now(),
        ]);

        return $this->successResponse(
            $this->formatVolunteerPayload($request->user(), $volunteer->fresh(['organization', 'shelter'])),
            'Volunteer location updated.'
        );
    }

    /**
     * Get the authenticated volunteer's dashboard summary, QR token, tasks, and attendance records.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $volunteer->load(['organization', 'shelter']);
        $qrToken = $this->verificationService->ensureQrToken($volunteer);

        $attendances = VolunteerAttendance::with('shelter')
            ->where('volunteer_id', $volunteer->volunteer_id)
            ->orderByDesc('check_in_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($a) => $this->verificationService->formatAttendance($a))
            ->values();

        $activeAttendance = $attendances->first(fn ($a) => in_array($a['status'], ['checked_in', 'on_duty'], true));

        $tasks = VolunteerTask::with('shelter')
            ->where('volunteer_id', $volunteer->volunteer_id)
            ->orderByDesc('id')
            ->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'title' => $t->title,
                'description' => $t->description,
                'category' => $t->category,
                'priority' => $t->priority,
                'status' => $t->status,
                'camp_name' => $t->shelter?->shelter_name,
                'due_at' => $t->due_at?->toIso8601String(),
            ]);

        $assignments = VolunteerAssignment::with(['shelter', 'emergencyRequest'])
            ->where('volunteer_id', $volunteer->volunteer_id)
            ->orderByDesc('id')
            ->get();

        return $this->successResponse([
            'volunteer' => $this->formatVolunteerPayload($request->user(), $volunteer),
            'qr_token' => $qrToken,
            'pin_status' => [
                'has_active_pin' => !empty($volunteer->pin_hash) && $volunteer->pin_expires_at && $volunteer->pin_expires_at->isFuture(),
                'expires_at' => $volunteer->pin_expires_at?->toIso8601String(),
                'locked_until' => $volunteer->pin_locked_until && $volunteer->pin_locked_until->isFuture()
                    ? $volunteer->pin_locked_until->toIso8601String()
                    : null,
            ],
            'active_attendance' => $activeAttendance,
            'attendance_history' => $attendances,
            'tasks' => $tasks,
            'assignments' => $assignments,
        ], 'Volunteer dashboard retrieved.');
    }

    /**
     * Get volunteer's opaque QR token and PIN expiry metadata (never exposing pin_hash).
     */
    public function qrPinStatus(Request $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $qrToken = $this->verificationService->ensureQrToken($volunteer);

        return $this->successResponse([
            'volunteer_id' => $volunteer->volunteer_id,
            'volunteer_code' => $volunteer->volunteer_code ?? ('VOL-' . $volunteer->volunteer_id),
            'qr_token' => $qrToken,
            'has_active_pin' => !empty($volunteer->pin_hash) && $volunteer->pin_expires_at && $volunteer->pin_expires_at->isFuture(),
            'pin_expires_at' => $volunteer->pin_expires_at?->toIso8601String(),
        ], 'Volunteer verification credentials retrieved.');
    }

    /**
     * Regenerate a single-use, 15-minute expiring 6-digit PIN hashed securely in DB.
     */
    public function regeneratePin(Request $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $result = $this->verificationService->regeneratePin($volunteer);

        return $this->successResponse($result, 'New one-time verification PIN generated (valid for 15 minutes).');
    }

    /**
     * Read-only attendance and duty timings belonging solely to the authenticated volunteer.
     */
    public function attendance(Request $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $records = VolunteerAttendance::with('shelter')
            ->where('volunteer_id', $volunteer->volunteer_id)
            ->orderByDesc('check_in_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($a) => $this->verificationService->formatAttendance($a))
            ->values();

        return $this->successResponse([
            'active_attendance' => $records->first(fn ($a) => in_array($a['status'], ['checked_in', 'on_duty'], true)),
            'records' => $records,
        ], 'Volunteer attendance history retrieved.');
    }

    /**
     * Validate a scanned dynamic Camp QR token and return camp details for volunteer confirmation.
     */
    public function previewCampQr(Request $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $validated = $request->validate([
            'qr_token' => 'required|string|max:120',
        ]);

        $result = $this->verificationService->validateDynamicCampQrForVolunteer(
            $volunteer,
            (string) $validated['qr_token']
        );

        if (! $result['ok']) {
            return $this->errorResponse($result['message'], $result['status']);
        }

        return $this->successResponse([
            'camp' => $result['camp'],
            'expires_at' => $result['expires_at'],
            'remaining_seconds' => $result['remaining_seconds'],
            'volunteer' => $result['volunteer'],
        ], 'Camp QR verified. Confirm check-in when ready.');
    }

    /**
     * Confirm and record a volunteer check-in against a valid 60-second dynamic Camp QR session.
     */
    public function confirmCampQrCheckIn(Request $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $validated = $request->validate([
            'qr_token' => 'required|string|max:120',
            'start_duty' => 'nullable|boolean',
        ]);

        $result = $this->verificationService->confirmDynamicCampQrCheckIn(
            $volunteer,
            (string) $validated['qr_token'],
            (bool) ($validated['start_duty'] ?? false)
        );

        if (! $result['ok']) {
            return $this->errorResponse($result['message'], $result['status']);
        }

        return $this->successResponse([
            'attendance' => $result['attendance'],
            'camp' => $result['camp'],
        ], 'Checked into camp successfully.', 201);
    }

    /**
     * Allow an authenticated volunteer to transition their active check-in to on-duty.
     */
    public function startDuty(Request $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $active = VolunteerAttendance::where('volunteer_id', $volunteer->volunteer_id)
            ->whereIn('status', ['checked_in', 'on_duty'])
            ->latest('id')
            ->first();

        if (! $active) {
            return $this->errorResponse('No active camp check-in found. Scan the camp QR or check in first.', 404);
        }

        if ($active->status !== 'checked_in') {
            return $this->errorResponse('Your duty shift has already started.', 422);
        }

        $updated = $this->verificationService->startDutyForAttendance($active);

        return $this->successResponse([
            'attendance' => $this->verificationService->formatAttendance($updated),
        ], 'Duty start time recorded.');
    }

    /**
     * Allow an authenticated volunteer to end their active duty shift (check-out) via Android/portal.
     */
    public function checkOut(Request $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $active = VolunteerAttendance::where('volunteer_id', $volunteer->volunteer_id)
            ->whereIn('status', ['checked_in', 'on_duty'])
            ->latest('id')
            ->first();

        if (! $active) {
            return $this->errorResponse('No active camp check-in or duty shift to check out.', 404);
        }

        $updated = $this->verificationService->checkOutAttendance($active);

        return $this->successResponse([
            'attendance' => $this->verificationService->formatAttendance($updated),
        ], 'Ended duty and recorded check-out time.');
    }

    private function findVolunteerAccountByIdentifier(string $identifier): ?User
    {
        if ($identifier === '') {
            return null;
        }

        if (str_contains($identifier, '@')) {
            return User::with('volunteer.organization', 'volunteer.shelter')
                ->whereRaw('LOWER(email) = ?', [strtolower($identifier)])
                ->first();
        }

        $volunteer = Volunteer::with('user')
            ->whereRaw('UPPER(volunteer_code) = ?', [strtoupper($identifier)])
            ->when(ctype_digit($identifier), fn ($q) => $q->orWhere('volunteer_id', (int) $identifier))
            ->first();

        return $volunteer?->user?->load('volunteer.organization', 'volunteer.shelter');
    }

    private function requireAuthenticatedVolunteer(Request $request): Volunteer|JsonResponse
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

    private function formatVolunteerPayload(User $user, Volunteer $volunteer): array
    {
        return [
            'user_id' => $user->id,
            'volunteer_id' => $volunteer->volunteer_id,
            'volunteer_code' => $volunteer->volunteer_code,
            'name' => $volunteer->name,
            'email' => $user->email,
            'role' => $user->role,
            'phone' => $volunteer->phone,
            'skills' => $volunteer->skills,
            'experience_years' => (int) ($volunteer->experience_years ?? 0),
            'assigned_area' => $volunteer->assigned_area,
            'is_available' => (bool) $volunteer->is_available,
            'assignment_status' => $volunteer->assignment_status,
            'current_activity' => $volunteer->current_activity,
            'current_latitude' => $volunteer->current_latitude,
            'current_longitude' => $volunteer->current_longitude,
            'location_shared_at' => $volunteer->location_shared_at?->toIso8601String(),
            'organization_id' => $volunteer->organization_id,
            'shelter_id' => $volunteer->shelter_id,
            'organization' => $volunteer->organization ? [
                'id' => $volunteer->organization->id,
                'name' => $volunteer->organization->name,
            ] : null,
            'shelter' => $volunteer->shelter ? [
                'shelter_id' => $volunteer->shelter->shelter_id,
                'shelter_name' => $volunteer->shelter->shelter_name,
                'area' => $volunteer->shelter->area,
            ] : null,
        ];
    }
}
