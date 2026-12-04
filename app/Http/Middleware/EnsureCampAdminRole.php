<?php

namespace App\Http\Middleware;

use App\Models\Shelter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCampAdminRole
{
    /**
     * Allow only active Camp Admin (camp_head / camp_admin) users assigned to an existing shelter.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (!$user->isCampAdmin()) {
            return response()->json(['message' => 'Camp Admin access required.'], 403);
        }

        if ($user->is_active === false) {
            return response()->json(['message' => 'Camp Admin account is deactivated.'], 403);
        }

        if (empty($user->shelter_id) || !Shelter::where('shelter_id', (int) $user->shelter_id)->exists()) {
            return response()->json(['message' => 'No assigned relief camp is linked to this Camp Admin account.'], 403);
        }

        return $next($request);
    }
}
