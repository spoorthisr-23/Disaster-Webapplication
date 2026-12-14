<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $indexPath = public_path('index.html');
    if (File::exists($indexPath)) {
        return response()->file($indexPath);
    }
    return view('welcome');
});

// Web Login View for Admins and Organizations (serves compiled React LoginView or Blade fallback)
Route::get('/login', function () {
    $indexPath = public_path('index.html');
    if (File::exists($indexPath)) {
        return response()->file($indexPath);
    }
    return view('auth.login');
})->name('login');

// Interactive Blade Security Demonstration (XSS & CSRF for panel presentation)
Route::get('/security-demo', function () {
    return view('security-demo');
});

Route::post('/security-demo/csrf-test', function () {
    return redirect('/security-demo')->with('csrf_success', 'Secret session token validated successfully! Request was processed.');
});

Route::get('/migrate-setup', function () {
    try {
        Artisan::call('migrate:fresh', [
            '--force' => true,
            '--seed' => true,
        ]);
        $output = Artisan::output();

        return response()->json([
            'status' => 'success',
            'output' => $output,
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
        ], 500);
    }
});

Route::fallback(function () {
    if (request()->is('api') || request()->is('api/*')) {
        return response()->json(['message' => 'API endpoint not found.'], 404);
    }
    $indexPath = public_path('index.html');
    if (File::exists($indexPath)) {
        return response()->file($indexPath);
    }
    return response()->json(['message' => 'Not Found'], 404);
});
