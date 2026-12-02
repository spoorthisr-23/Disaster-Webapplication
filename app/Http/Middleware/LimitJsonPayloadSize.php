<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LimitJsonPayloadSize
{
    /**
     * Enforce strict payload size limits before controller parsing to prevent request-size abuse.
     */
    public function handle(Request $request, Closure $next, int $maxKilobytes = 64): Response
    {
        $maxBytes = $maxKilobytes * 1024;
        $contentLength = (int) $request->header('Content-Length', 0);
        $actualLength = strlen((string) $request->getContent());

        if ($contentLength > $maxBytes || $actualLength > $maxBytes) {
            return response()->json([
                'success' => false,
                'message' => 'Request payload too large.',
                'data' => null,
                'errors' => [
                    'payload' => ["Request size exceeds the {$maxKilobytes} KB limit."],
                ],
            ], 413);
        }

        return $next($request);
    }
}
