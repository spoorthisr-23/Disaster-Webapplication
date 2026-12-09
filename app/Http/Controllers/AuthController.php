<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Authenticate registered web portal users across roles and issue a Sanctum Bearer token.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $email = strtolower(trim((string) $validated['email']));
        $user = User::with(['organization', 'shelter', 'volunteer'])
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Invalid email or password.',
            ], 401);
        }

        if ($user->is_active === false) {
            return response()->json([
                'message' => 'This account has been deactivated. Contact an administrator.',
            ], 403);
        }

        if ($user->isVolunteer()) {
            return response()->json([
                'message' => 'Volunteer accounts are mobile-only. Please sign in using the Disaster Relief Android app.',
            ], 403);
        }

        $token = $user->createToken('auth-session-token')->plainTextToken;

        return response()->json([
            'message' => 'Login successful.',
            'token' => $token,
            'redirect_to' => $this->resolveRedirectPath($user),
            'user' => $this->formatAuthenticatedUser($user),
        ]);
    }

    /**
     * Get the authenticated user profile and role-scoped context.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->load(['organization', 'shelter', 'volunteer']);
        $volunteer = $user->volunteer ?? ($user->isVolunteer() ? $user->resolveVolunteer() : null);

        return response()->json([
            'redirect_to' => $this->resolveRedirectPath($user),
            'user' => $this->formatAuthenticatedUser($user, $volunteer),
        ]);
    }

    private function formatAuthenticatedUser(User $user, mixed $volunteer = null): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'organization_id' => $user->organization_id,
            'shelter_id' => $user->shelter_id,
            'volunteer_id' => $user->volunteer_id ?? $volunteer?->volunteer_id,
            'volunteer_code' => $volunteer?->volunteer_code,
            'organization' => $user->organization,
            'shelter' => $user->shelter,
            'volunteer' => $volunteer,
        ];
    }

    private function resolveRedirectPath(User $user): string
    {
        return match (strtolower((string) $user->role)) {
            'admin' => '/admin',
            'organization' => '/organization',
            'camp_head', 'camp_admin' => '/camp-admin',
            default => '/',
        };
    }

    /**
     * Logout and revoke tokens.
     */
    public function logout(Request $request): JsonResponse
    {
        if ($request->user() && $request->user()->currentAccessToken()) {
            $request->user()->currentAccessToken()->delete();
        }

        Auth::guard('web')->logout();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }
}

