<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOrganizationRole
{
    /**
     * Allow only active Organization Admin accounts linked to an existing organization.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! $user->isOrganization()) {
            return response()->json(['message' => 'Organization Admin access required.'], 403);
        }

        if ($user->is_active === false) {
            return response()->json(['message' => 'Organization account is deactivated.'], 403);
        }

        if (empty($user->organization_id) || ! Organization::where('id', (int) $user->organization_id)->exists()) {
            return response()->json(['message' => 'No active organization is linked to this account.'], 403);
        }

        return $next($request);
    }
}
