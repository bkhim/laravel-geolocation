<?php

namespace Bkhim\Geolocation;

use Bkhim\Geolocation\Addons\Anonymization\IpAnonymizer;
use Bkhim\Geolocation\Addons\Gdpr\LocationConsentManager;
use Bkhim\Geolocation\Addons\Middleware\GeoMiddleware;
use Bkhim\Geolocation\Addons\Middleware\GeoRateLimitMiddleware;
use Bkhim\Geolocation\Addons\Middleware\SecurityCheckMiddleware;
use Bkhim\Geolocation\Console\AuditCommand;
use Bkhim\Geolocation\Console\CacheCommand;
use Bkhim\Geolocation\Console\GeolocationCommand;
use Bkhim\Geolocation\Console\InstallCommand;
use Bkhim\Geolocation\Console\PruneOldDataCommand;
use Bkhim\Geolocation\Console\UpdateMaxMindCommand;
use Bkhim\Geolocation\Contracts\AuditLoggerInterface;
use Bkhim\Geolocation\Contracts\DeviceFingerprinter;
use Bkhim\Geolocation\Fingerprinters\UserAgentFingerprinter;
use Bkhim\Geolocation\Events\LoginLocationRecorded;
use Bkhim\Geolocation\Listeners\CheckLoginSecurity;
use Bkhim\Geolocation\Listeners\RecordAuthLoginAttempts;
use Bkhim\Geolocation\Services\AnomalyDetector;
use Bkhim\Geolocation\Services\AuditLogger;
use Bkhim\Geolocation\Services\IpReputation\IpReputationManager;
use Bkhim\Geolocation\Services\LoginSecurityManager;
use Bkhim\Geolocation\Services\ThreatIntelligenceService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Class GeolocationServiceProvider.
 *
 * @author Adriano Rosa <https://adrianorosa.com>
 *
 * @date 2019-08-13 10:04
 */
class GeolocationServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/geolocation.php', 'geolocation');

        $this->app->singleton(AuditLoggerInterface::class, AuditLogger::class);

        $this->app->singleton('geolocation', function ($app) {
            $cacheStore = config('geolocation.cache.store');

            try {
                $cacheRepository = $cacheStore ? $app['cache']->store($cacheStore) : $app['cache']->driver();

                // Validate cache store exists and is working
                if ($cacheStore && ! $cacheRepository) {
                    throw new \InvalidArgumentException(
                        "Cache store '{$cacheStore}' is not configured. Please check your cache configuration."
                    );
                }

            } catch (\Exception $e) {
                // Log cache configuration issue but don't fail the service
                if ($app->bound('log')) {
                    $app['log']->warning('Geolocation cache configuration issue: '.$e->getMessage());
                }

                // Fallback to default cache driver
                $cacheRepository = $app['cache']->driver();
            }

            return new GeolocationManager(
                config('geolocation'),
                $cacheRepository
            );
        });

        // Register shared services
        $this->app->singleton(AnomalyDetector::class);
        $this->app->singleton(ThreatIntelligenceService::class);
        $this->app->singleton(LoginSecurityManager::class);
        $this->app->singleton(IpReputationManager::class);

        $this->app->bind(DeviceFingerprinter::class, function ($app) {
            $class = config('geolocation.login_security.device_fingerprinter', UserAgentFingerprinter::class);

            return is_string($class) && class_exists($class)
                ? $app->make($class)
                : new UserAgentFingerprinter;
        });

        // Register addons if enabled
        $this->registerAddons();
    }

    public function boot()
    {
        // Validate configuration
        $this->validateConfiguration();

        // Publish config file
        $this->publishes([
            __DIR__.'/../config/geolocation.php' => config_path('geolocation.php'),
        ], 'geolocation-config');

        // Publish translations
        $this->publishes([
            __DIR__.'/../translations' => resource_path('lang/vendor/geolocation'),
        ], 'geolocation-translations');

        // Publish migrations to the application's database/migrations directory
        $this->publishes([
            __DIR__.'/../database/migrations/' => database_path('migrations'),
        ], 'geolocation-migrations');

        // Create the directory if it doesn't exist
        $this->ensureStorageDirectoryExists();

        // Load translations and mail views
        $this->loadTranslationsFrom(__DIR__.'/../translations', 'geolocation');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'geolocation');

        // Register console commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                GeolocationCommand::class,
                CacheCommand::class,
                AuditCommand::class,
                UpdateMaxMindCommand::class,
                PruneOldDataCommand::class,
                InstallCommand::class,
            ]);
        }

        // Register the login-security listener once (not per model using the
        // trait) so security events are not dispatched multiple times.
        if (config('geolocation.security.events_enabled', true)) {
            Event::listen(LoginLocationRecorded::class, CheckLoginSecurity::class);
        }

        // Record and score logins from Laravel's own auth events.
        if (config('geolocation.login_security.enabled', true)
            && config('geolocation.login_security.auto_record', true)) {
            Event::listen(Login::class, [RecordAuthLoginAttempts::class, 'handleLogin']);
            Event::listen(Failed::class, [RecordAuthLoginAttempts::class, 'handleFailed']);
        }

        $this->bootAddons();
    }

    /**
     * Validate package configuration.
     *
     * @throws \InvalidArgumentException
     */
    protected function validateConfiguration(): void
    {
        $driver = config('geolocation.drivers.default');
        $providers = config('geolocation.providers', []);

        // Validate default driver is configured
        if (! array_key_exists($driver, $providers)) {
            throw new \InvalidArgumentException(
                "Default geolocation driver '{$driver}' is not configured in config('geolocation.providers')"
            );
        }

        // Validate required API keys based on driver
        switch ($driver) {
            case 'ipinfo':
                if (empty(config('geolocation.providers.ipinfo.access_token'))) {
                    throw new \InvalidArgumentException(
                        "IpInfo driver is selected but 'GEOLOCATION_IPINFO_ACCESS_TOKEN' is not set in environment"
                    );
                }
                break;
            case 'ipstack':
                if (empty(config('geolocation.providers.ipstack.access_key'))) {
                    throw new \InvalidArgumentException(
                        "IPStack driver is selected but 'GEOLOCATION_IPSTACK_ACCESS_KEY' is not set in environment"
                    );
                }
                break;
            case 'ipgeolocation':
                if (empty(config('geolocation.providers.ipgeolocation.api_key'))) {
                    throw new \InvalidArgumentException(
                        "IPGeolocation driver is selected but 'GEOLOCATION_IPGEOLOCATION_API_KEY' is not set in environment"
                    );
                }
                break;
            case 'maxmind':
                $dbPath = config('geolocation.providers.maxmind.database_path');
                if (empty($dbPath)) {
                    throw new \InvalidArgumentException(
                        "MaxMind driver is selected but 'MAXMIND_DATABASE_PATH' is not configured"
                    );
                }
                break;
                // ipapi doesn't require API key - no validation needed
        }
    }

    protected function ensureStorageDirectoryExists(): void
    {
        $storagePath = storage_path('app/geoip');

        if (! file_exists($storagePath)) {
            mkdir($storagePath, 0755, true);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function provides()
    {
        return ['geolocation'];
    }

    protected function registerAddons(): void
    {
        // Addon services are registered unconditionally: they read their
        // config at call time, and the facades should always resolve. Gating
        // them behind config previously caused "Target class not found" errors
        // when an addon was toggled on after boot.
        $this->app->singleton(IpAnonymizer::class, fn ($app) => new IpAnonymizer);
        $this->app->singleton(LocationConsentManager::class, fn ($app) => new LocationConsentManager);
    }

    protected function bootAddons(): void
    {
        // Always alias the middleware. Each middleware checks its own
        // feature flag on every request, so registering is cheap and avoids
        // the previous bug where `geo.ratelimit` did not exist unless the
        // unrelated `addons.middleware.enabled` flag was on.
        $router = $this->app['router'];
        $router->aliasMiddleware('geo.allow', GeoMiddleware::class);
        $router->aliasMiddleware('geo.deny', GeoMiddleware::class);
        $router->aliasMiddleware('geo.ratelimit', GeoRateLimitMiddleware::class);
        $router->aliasMiddleware('geo.security', SecurityCheckMiddleware::class);

        // Register GDPR consent routes if enabled
        $this->registerGdprRoutes();
    }

    protected function registerGdprRoutes(): void
    {
        if (! config('geolocation.addons.gdpr.routes.enabled', false)) {
            return;
        }

        $routes = config('geolocation.addons.gdpr.routes', []);
        $giveRoute = $routes['give'] ?? '/consent/accept';
        $withdrawRoute = $routes['withdraw'] ?? '/consent/withdraw';

        $this->app['router']->post($giveRoute, function () {
            app(LocationConsentManager::class)->giveConsent();

            return response()->json(['success' => true]);
        })->name('geolocation.consent.give');

        $this->app['router']->post($withdrawRoute, function () {
            app(LocationConsentManager::class)->withdrawConsent();

            return response()->json(['success' => true]);
        })->name('geolocation.consent.withdraw');
    }
}
