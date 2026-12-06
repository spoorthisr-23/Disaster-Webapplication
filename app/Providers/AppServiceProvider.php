<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('public-sos', function (Request $request) {
            return [
                Limit::perMinute(10)->by('sos-min:' . $request->ip()),
                Limit::perHour(60)->by('sos-hour:' . $request->ip()),
            ];
        });

        RateLimiter::for('offline-sync', function (Request $request) {
            return Limit::perMinute(20)->by('sync:' . $request->ip());
        });

        RateLimiter::for('public-read', function (Request $request) {
            return Limit::perMinute(60)->by('read:' . $request->ip());
        });

        RateLimiter::for('volunteer-auth', function (Request $request) {
            $identifier = strtolower((string) ($request->input('identifier') ?? $request->input('email') ?? ''));

            return Limit::perMinute(5)->by('vol-auth:' . $request->ip() . '|' . $identifier);
        });

        RateLimiter::for('volunteer-password-reset', function (Request $request) {
            $identifier = strtolower((string) ($request->input('identifier') ?? $request->input('email') ?? ''));

            return Limit::perMinutes(10, 3)->by('vol-reset:' . $request->ip() . '|' . $identifier);
        });

        RateLimiter::for('camp-verify', function (Request $request) {
            $actor = $request->user()?->id ?? $request->ip();

            return Limit::perMinute(15)->by('camp-verify:' . $actor);
        });

        RateLimiter::for('camp-qr-generate', function (Request $request) {
            $actor = $request->user()?->id ?? $request->ip();

            return Limit::perMinute(20)->by('camp-qr-gen:' . $actor);
        });

        RateLimiter::for('volunteer-camp-qr', function (Request $request) {
            $actor = $request->user()?->volunteer_id ?? $request->user()?->id ?? $request->ip();

            return Limit::perMinute(15)->by('vol-camp-qr:' . $actor);
        });

        Gate::define('viewApiDocs', function (?User $user = null): bool {
            if (app()->environment('local', 'testing')) {
                return true;
            }

            if (filter_var(env('OPENAPI_DOCS_ENABLED', false), FILTER_VALIDATE_BOOL)) {
                return true;
            }

            return $user !== null && $user->isAdmin();
        });
    }
}
