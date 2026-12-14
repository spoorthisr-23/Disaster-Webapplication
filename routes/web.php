<?php

use App\Http\Controllers\WebController;
use Illuminate\Support\Facades\Route;

Route::get('/', [WebController::class, 'spa']);

// Web Login View for Admins and Organizations (serves compiled React LoginView or Blade fallback)
Route::get('/login', [WebController::class, 'login'])->name('login');
Route::get('/volunteer/reset-password', [WebController::class, 'showVolunteerResetPassword'])->name('volunteer.password.reset');

// Interactive Blade Security Demonstration (XSS & CSRF for panel presentation)
Route::get('/security-demo', [WebController::class, 'securityDemo']);
Route::post('/security-demo/csrf-test', [WebController::class, 'securityDemoCsrf']);

Route::get('/migrate-setup', [WebController::class, 'migrateSetup']);

Route::fallback([WebController::class, 'fallback']);
