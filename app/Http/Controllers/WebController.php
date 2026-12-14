<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;

class WebController extends Controller
{
    /**
     * Serve the compiled React SPA entrypoint or welcome fallback.
     */
    public function spa(): Response|View
    {
        $indexPath = public_path('index.html');
        if (File::exists($indexPath)) {
            return response()->file($indexPath);
        }

        return view('welcome');
    }

    /**
     * Serve the web login view (compiled React LoginView or Blade fallback).
     */
    public function login(): Response|View
    {
        $indexPath = public_path('index.html');
        if (File::exists($indexPath)) {
            return response()->file($indexPath);
        }

        return view('auth.login');
    }

    /**
     * Render the interactive Blade security demonstration page.
     */
    public function securityDemo(): View
    {
        return view('security-demo');
    }

    /**
     * Handle CSRF form submission on the Blade security demonstration page.
     */
    public function securityDemoCsrf(): RedirectResponse
    {
        return redirect('/security-demo')->with(
            'csrf_success',
            'Secret session token validated successfully! Request was processed.'
        );
    }

    /**
     * Execute fresh migrations and seeds when invoked explicitly on setup.
     */
    public function migrateSetup(): JsonResponse
    {
        try {
            Artisan::call('migrate:fresh', [
                '--force' => true,
                '--seed' => true,
            ]);

            return response()->json([
                'status' => 'success',
                'output' => Artisan::output(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ], 500);
        }
    }

    /**
     * Render the Volunteer Password Reset HTML page opened from the email reset link.
     */
    public function showVolunteerResetPassword(Request $request): View
    {
        return view('auth.volunteer-reset-password', [
            'token' => (string) $request->query('token', ''),
            'email' => (string) $request->query('email', ''),
        ]);
    }

    /**
     * Fallback SPA handler for non-API client routes.
     */
    public function fallback(): Response
    {
        if (request()->is('api') || request()->is('api/*')) {
            return response()->json(['message' => 'API endpoint not found.'], 404);
        }

        $indexPath = public_path('index.html');
        if (File::exists($indexPath)) {
            return response()->file($indexPath);
        }

        return response()->json(['message' => 'Not Found'], 404);
    }
}
