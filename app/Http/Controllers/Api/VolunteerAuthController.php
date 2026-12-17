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
use App\Notifications\VolunteerDutyAssignedNotification;
use App\Services\VolunteerDispatchService;
use App\Services\VolunteerVerificationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class VolunteerAuthController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly VolunteerVerificationService $verificationService,
        private readonly VolunteerDispatchService $dispatchService,
    ) {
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
        $token = $user->createToken('volunteer-android')->plainTextToken;

        return $this->successResponse([
            'token' => $token,
            'token_type' => 'Bearer',
            'volunteer' => $this->formatVolunteerPayload($user, $volunteer),
        ], 'Login successful.');
    }

    /**
     * Send a secure password reset email link backed by Laravel's Password broker & password_reset_tokens.
     */
    public function forgotPassword(VolunteerForgotPasswordRequest $request): JsonResponse
    {
        $identifier = trim((string) ($request->input('identifier') ?? $request->input('email')));
        $user = $this->findVolunteerAccountByIdentifier($identifier);

        if ($user && ($user->isVolunteer() || $user->volunteer) && $user->is_active !== false) {
            try {
                Password::broker()->sendResetLink(['email' => $user->email]);
            } catch (\Throwable $e) {
                Log::warning('Volunteer password reset link email dispatch failed.', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $expireMinutes = (int) config('auth.passwords.' . config('auth.defaults.passwords', 'users') . '.expire', 60);

        return $this->successResponse(
            ['expires_in_minutes' => $expireMinutes],
            'If a matching volunteer account exists, a password reset link has been sent to your registered email address.'
        );
    }

    /**
     * Verify a single-use password reset link token, update the hashed password, and revoke active Sanctum tokens.
     */
    public function resetPassword(VolunteerResetPasswordRequest $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email')));
        /** @var User|null $user */
        $user = User::with('volunteer')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if (!$user || (!$user->isVolunteer() && !$user->volunteer) || $user->is_active === false) {
            return $this->errorResponse('This password reset link is invalid or has expired.', 422, [
                'token' => ['This password reset link is invalid or has expired.'],
            ]);
        }

        $credentials = [
            'email' => $user->email,
            'token' => (string) $request->input('token'),
            'password' => (string) $request->input('password'),
            'password_confirmation' => (string) $request->input('password_confirmation'),
        ];

        $status = Password::broker()->reset(
            $credentials,
            function (User $resetUser, #[\SensitiveParameter] string $password): void {
                DB::transaction(function () use ($resetUser, $password) {
                    $resetUser->forceFill([
                        'password' => Hash::make($password),
                        'remember_token' => Str::random(60),
                    ])->save();

                    $resetUser->tokens()->delete();
                });
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return $this->successResponse(null, 'Password has been reset successfully. Please log in again.');
        }

        if ($status === Password::RESET_THROTTLED) {
            return $this->errorResponse('Too many password reset attempts. Please try again shortly.', 429);
        }

        return $this->errorResponse('This password reset link is invalid or has expired.', 422, [
            'token' => ['This password reset link is invalid or has expired.'],
        ]);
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
     * Get the authenticated volunteer's dashboard summary, PIN status, tasks, and attendance records.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $volunteer->load(['organization', 'shelter']);

        /** @var \Illuminate\Database\Eloquent\Collection<int, VolunteerAttendance> $attendanceRows */
        $attendanceRows = VolunteerAttendance::with('shelter')
            ->where('volunteer_id', $volunteer->volunteer_id)
            ->orderByDesc('check_in_at')
            ->orderByDesc('id')
            ->get();

        $attendances = $attendanceRows
            ->map(fn (VolunteerAttendance $a) => $this->verificationService->formatAttendance($a))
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

        /** @var \Illuminate\Database\Eloquent\Collection<int, VolunteerAssignment> $assignmentRows */
        $assignmentRows = VolunteerAssignment::with(['shelter', 'emergencyRequest'])
            ->where('volunteer_id', $volunteer->volunteer_id)
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->get();

        $assignments = $assignmentRows
            ->map(fn (VolunteerAssignment $a) => $this->dispatchService->formatAssignment($a))
            ->values();

        return $this->successResponse([
            'volunteer' => $this->formatVolunteerPayload($request->user(), $volunteer),
            'unread_notifications_count' => $request->user()
                ->unreadNotifications()
                ->where('type', VolunteerDutyAssignedNotification::class)
                ->count(),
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
     * Get volunteer's PIN expiry metadata (never exposing pin_hash).
     */
    public function pinStatus(Request $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        return $this->successResponse([
            'volunteer_id' => $volunteer->volunteer_id,
            'volunteer_code' => $volunteer->volunteer_code ?? ('VOL-' . $volunteer->volunteer_id),
            'has_active_pin' => !empty($volunteer->pin_hash) && $volunteer->pin_expires_at && $volunteer->pin_expires_at->isFuture(),
            'pin_expires_at' => $volunteer->pin_expires_at?->toIso8601String(),
        ], 'Volunteer PIN verification status retrieved.');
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

        /** @var \Illuminate\Database\Eloquent\Collection<int, VolunteerAttendance> $attendanceRows */
        $attendanceRows = VolunteerAttendance::with('shelter')
            ->where('volunteer_id', $volunteer->volunteer_id)
            ->orderByDesc('check_in_at')
            ->orderByDesc('id')
            ->get();

        $records = $attendanceRows
            ->map(fn (VolunteerAttendance $a) => $this->verificationService->formatAttendance($a))
            ->values();

        return $this->successResponse([
            'active_attendance' => $records->first(fn ($a) => in_array($a['status'], ['checked_in', 'on_duty'], true)),
            'records' => $records,
        ], 'Volunteer attendance history retrieved.');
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
            return $this->errorResponse('No active camp check-in found. Complete PIN verification and check in first.', 404);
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

    /**
     * Retrieve duty assignment notifications (with affected person GPS coordinates) for the authenticated volunteer.
     */
    public function notifications(Request $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $user = $request->user();
        $unreadOnly = $request->boolean('unread_only');

        $all = $user->notifications()
            ->where('type', VolunteerDutyAssignedNotification::class)
            ->orderByDesc('created_at')
            ->limit(30)
            ->get();

        $unreadCount = $all->count() < 30
            ? $all->whereNull('read_at')->count()
            : $user->unreadNotifications()
                ->where('type', VolunteerDutyAssignedNotification::class)
                ->count();

        $filtered = $unreadOnly ? $all->whereNull('read_at')->values() : $all;

        $assignmentIds = $filtered
            ->map(fn ($n) => (int) ($n->data['assignment_id'] ?? 0))
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $assignmentsById = $assignmentIds !== []
            ? VolunteerAssignment::with('emergencyRequest:id,status')
                ->whereIn('id', $assignmentIds)
                ->where('volunteer_id', $volunteer->volunteer_id)
                ->get()
                ->keyBy('id')
            : collect();

        return $this->successResponse([
            'unread_count' => $unreadCount,
            'notifications' => $filtered->map(function ($n) use ($assignmentsById) {
                $assignmentId = (int) ($n->data['assignment_id'] ?? 0);

                return $this->dispatchService->formatNotification(
                    $n,
                    $assignmentId > 0 ? $assignmentsById->get($assignmentId) : null
                );
            })->values(),
        ], 'Volunteer duty notifications retrieved.');
    }

    /**
     * Mark a single volunteer duty notification as read.
     */
    public function markNotificationRead(Request $request, string $notificationId): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $user = $request->user();
        $notification = $user->notifications()
            ->where('id', $notificationId)
            ->where('type', VolunteerDutyAssignedNotification::class)
            ->first();

        if (! $notification) {
            return $this->errorResponse('Notification not found.', 404);
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        $unreadCount = $user->unreadNotifications()
            ->where('type', VolunteerDutyAssignedNotification::class)
            ->count();

        $freshNotification = $notification->fresh();
        $assignmentId = (int) ($freshNotification->data['assignment_id'] ?? 0);
        $assignment = $assignmentId > 0
            ? VolunteerAssignment::with('emergencyRequest:id,status')
                ->where('id', $assignmentId)
                ->where('volunteer_id', $volunteer->volunteer_id)
                ->first()
            : null;

        return $this->successResponse([
            'notification' => $this->dispatchService->formatNotification($freshNotification, $assignment),
            'unread_count' => $unreadCount,
        ], 'Notification marked as read.');
    }

    /**
     * Mark all unread volunteer duty notifications as read.
     */
    public function markAllNotificationsRead(Request $request): JsonResponse
    {
        $volunteer = $this->requireAuthenticatedVolunteer($request);
        if ($volunteer instanceof JsonResponse) {
            return $volunteer;
        }

        $request->user()
            ->unreadNotifications()
            ->where('type', VolunteerDutyAssignedNotification::class)
            ->update(['read_at' => now()]);

        return $this->successResponse([
            'unread_count' => 0,
        ], 'All duty notifications marked as read.');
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

        if (! $volunteer) {
            return null;
        }

        $linkedUser = $volunteer->user
            ?? User::where('volunteer_id', $volunteer->volunteer_id)->first();

        return $linkedUser?->load('volunteer.organization', 'volunteer.shelter');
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
