<?php

use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\EnsureCampAdminRole;
use App\Http\Middleware\EnsureOrganizationRole;
use App\Http\Middleware\LimitJsonPayloadSize;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'limit.json' => LimitJsonPayloadSize::class,
            'admin' => EnsureAdminRole::class,
            'camp_admin' => EnsureCampAdminRole::class,
            'organization' => EnsureOrganizationRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isAndroidApi = static fn (Request $request): bool =>
            $request->is('api/emergency-alerts*')
            || $request->is('api/offline-alerts/*')
            || $request->is('api/volunteer*')
            || $request->is('api/assignments*')
            || $request->is('api/v1/*');

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $e, Request $request) use ($isAndroidApi) {
            if ($isAndroidApi($request)) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage() ?: 'Validation failed.',
                    'data' => null,
                    'errors' => $e->errors(),
                ], 422);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isAndroidApi) {
            if ($isAndroidApi($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated.',
                    'data' => null,
                    'errors' => null,
                ], 401);
            }
        });

        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) use ($isAndroidApi) {
            if ($isAndroidApi($request)) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage() ?: 'Forbidden.',
                    'data' => null,
                    'errors' => null,
                ], 403);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($isAndroidApi) {
            if ($isAndroidApi($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Too many requests. Please try again later.',
                    'data' => null,
                    'errors' => null,
                ], 429, $e->getHeaders());
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($isAndroidApi) {
            if ($isAndroidApi($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Resource not found.',
                    'data' => null,
                    'errors' => null,
                ], 404);
            }
        });
    })->create();
