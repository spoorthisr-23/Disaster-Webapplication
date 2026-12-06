<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    public function handle(
        Request $request,
        Closure $next,
        string $permission
    ): Response {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated.',
                'authorized' => false
            ], 401);
        }

        $role = $user->role;

        // Resolve organization-specific roles.
        if (!$user->hasPermission($permission)) {
            return response()->json([
                'message' => 'You are not authorized to perform this action.',
                'authorized' => false
            ], 403);
        }

        return $next($request);
    }
}
