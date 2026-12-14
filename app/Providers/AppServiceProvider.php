<?php

namespace App\Providers;

use App\Mail\WasmerMailTransport;
use App\Models\Shelter;
use App\Models\SupplyRequest;
use App\Models\User;
use App\Policies\ShelterPolicy;
use App\Policies\SupplyRequestPolicy;
use App\Services\Routing\OsrmRoutingProvider;
use App\Services\Routing\RoadRoutingProviderInterface;
use Dedoc\Scramble\CacheableGenerator;
use Dedoc\Scramble\Contracts\RouteProvider;
use Dedoc\Scramble\Generator;
use Dedoc\Scramble\GeneratorConfig;
use Dedoc\Scramble\GeneratorResult;
use Dedoc\Scramble\OpenApiVersion;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\OperationBuilder;
use Dedoc\Scramble\Support\ProNudge\ProNudgeCollector;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(RoadRoutingProviderInterface::class, function () {
            $providerKey = (string) (config('routing.default') ?: 'osrm');
            $driver = (string) config("routing.providers.{$providerKey}.driver", $providerKey);

            return match ($driver) {
                default => new OsrmRoutingProvider(),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(SupplyRequest::class, SupplyRequestPolicy::class);
        Gate::policy(Shelter::class, ShelterPolicy::class);

        Mail::extend('wasmer', function (array $config = []) {
            return new WasmerMailTransport(
                url: (string) ($config['endpoint'] ?? env('SENDMAIL_API_URL', 'https://registry.wasmer.io/api/v1/mail')),
                token: (string) ($config['token'] ?? env('SENDMAIL_API_TOKEN', '')),
                sender: (string) ($config['sender'] ?? env('SENDMAIL_API_SENDER', '')),
                timeout: (int) ($config['timeout'] ?? env('MAIL_TIMEOUT', 15)),
            );
        });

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

        RateLimiter::for('volunteer-reset-submit', function (Request $request) {
            $email = strtolower((string) ($request->input('email') ?? ''));

            return Limit::perMinutes(10, 5)->by('vol-reset-submit:' . $request->ip() . '|' . $email);
        });

        RateLimiter::for('camp-verify', function (Request $request) {
            $actor = $request->user()?->id ?? $request->ip();

            return Limit::perMinute(15)->by('camp-verify:' . $actor);
        });

        $this->app->bind(Generator::class, function ($app) {
            return new class(
                $app->make(OperationBuilder::class),
                $app->make(RouteProvider::class),
            ) extends Generator {
                public function generate(GeneratorConfig $config): GeneratorResult
                {
                    if (! app()->runningUnitTests() && function_exists('set_time_limit')) {
                        @set_time_limit(120);
                    }

                    $result = parent::generate($config);

                    if (! app()->runningUnitTests()) {
                        $store = config('scramble.cache.store');
                        $baseKey = config('scramble.cache.key');

                        if (is_string($store) && is_string($baseKey)) {
                            $arrayKey = $baseKey . ':' . $config->name . ':spec_array:' . $config->openApiVersion()->value;
                            $spec = $result->spec($config->openApiVersion());

                            rescue(fn () => cache()->store($store)->forever($arrayKey, $spec), null, false);
                        }
                    }

                    return $result;
                }
            };
        });

        $this->app->singleton(CacheableGenerator::class, function ($app) {
            return new class($app->make(Generator::class)) extends CacheableGenerator {
                public function __construct(private Generator $innerGenerator)
                {
                    parent::__construct($innerGenerator);
                }

                public function generate(GeneratorConfig $config): GeneratorResult
                {
                    if (! app()->runningUnitTests()) {
                        $store = config('scramble.cache.store');
                        $baseKey = config('scramble.cache.key');

                        if (is_string($store) && is_string($baseKey)) {
                            $key = $baseKey . ':' . $config->name;
                            $versionKey = $key . ':_version';
                            $arrayKey = $key . ':spec_array:' . $config->openApiVersion()->value;

                            $hasVersion = rescue(fn () => cache()->store($store)->has($versionKey), false, false);
                            $cachedSpec = $hasVersion
                                ? rescue(fn () => cache()->store($store)->get($arrayKey), null, false)
                                : null;

                            if (is_array($cachedSpec)) {
                                return new class($cachedSpec) extends GeneratorResult {
                                    /** @param array<mixed, mixed> $cachedSpec */
                                    public function __construct(private array $cachedSpec) {}

                                    /** @return array<mixed, mixed> */
                                    public function spec(OpenApiVersion $version = OpenApiVersion::V3_1): array
                                    {
                                        return $this->cachedSpec;
                                    }

                                    public function openApi(): OpenApi
                                    {
                                        return new OpenApi('3.1.0');
                                    }

                                    public function diagnostics(): Collection
                                    {
                                        return collect();
                                    }

                                    public function proNudge(): ProNudgeCollector
                                    {
                                        return new ProNudgeCollector;
                                    }
                                };
                            }

                            $result = $this->innerGenerator->generate($config);
                            rescue(fn () => self::store($config, $result), null, false);

                            return $result;
                        }
                    }

                    return $this->innerGenerator->generate($config);
                }
            };
        });

        Gate::define('viewApiDocs', function (?User $user = null): bool {
            if (app()->environment('local', 'testing')) {
                return true;
            }

            if (filter_var(config('scramble.docs_enabled', false), FILTER_VALIDATE_BOOL)) {
                return true;
            }

            return $user !== null && $user->isAdmin();
        });
    }
}
