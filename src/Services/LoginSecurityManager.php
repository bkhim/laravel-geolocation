<?php

namespace Bkhim\Geolocation\Services;

use Bkhim\Geolocation\Addons\Anonymization\IpAnonymizer;
use Bkhim\Geolocation\Contracts\DeviceFingerprinter;
use Bkhim\Geolocation\Contracts\SecurityAction;
use Bkhim\Geolocation\Contracts\SecurityCheck;
use Bkhim\Geolocation\Contracts\SecurityPreset;
use Bkhim\Geolocation\Events\LoginAttemptRecorded;
use Bkhim\Geolocation\Events\SuspiciousLoginDetected;
use Bkhim\Geolocation\Fingerprinters\UserAgentFingerprinter;
use Bkhim\Geolocation\GeolocationDetails;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Presets\DefaultPreset;
use Bkhim\Geolocation\Presets\NonePreset;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Scores login attempts and runs the configured security actions.
 */
class LoginSecurityManager
{
    protected ?Closure $presetResolver = null;

    protected ?bool $tableReady = null;

    /** @var array<string, GeolocationDetails|null> */
    protected array $locations = [];

    public function enabled(): bool
    {
        return (bool) config('geolocation.login_security.enabled', true);
    }

    public function autoRecord(): bool
    {
        return (bool) config('geolocation.login_security.auto_record', true);
    }

    /**
     * Choose the preset per login (return a class-string or an instance).
     */
    public function determinePresetUsing(Closure $resolver): void
    {
        $this->presetResolver = $resolver;
    }

    public function recordSuccessfulLogin(
        mixed $user,
        ?string $guard = null,
        ?Request $request = null,
        array $properties = []
    ): ?LoginAttempt {
        if (! $this->tableReady()) {
            return null;
        }

        $request = $request ?? (app()->bound('request') ? request() : null);
        $ip = $request?->ip();
        [$storedIp, $ipHash] = $this->storeIp($ip);

        $model = $this->model();
        $attempt = new $model;

        $attempt->fill([
            'guard' => $guard,
            'successful' => true,
            'blocked' => false,
            'ip' => $storedIp,
            'ip_hash' => $ipHash,
            'user_agent' => $request?->userAgent(),
            'properties' => $properties ?: null,
        ]);

        if (is_object($user)) {
            $attempt->authenticatable()->associate($user);
        }

        $attempt->rawIp = $ip;
        $attempt->created_at = now();

        // Resolve before the location lookup and fingerprint: NonePreset only
        // records the attempt, with no external calls or device identity.
        $preset = $this->presetFor($attempt);

        if ($preset instanceof NonePreset) {
            $attempt->save();

            Event::dispatch(new LoginAttemptRecorded($attempt));

            return $attempt;
        }

        $location = $ip ? $this->locate($ip) : null;

        $attempt->fill([
            'country_code' => $location?->getCountryCode(),
            'continent_code' => $location?->getContinentCode(),
            'city' => $location?->getCity(),
            'region' => $location?->getRegion(),
            'latitude' => $location?->getLatitude(),
            'longitude' => $location?->getLongitude(),
            'device_fingerprint' => $this->fingerprinter()->fingerprint($request),
        ]);

        $attempt->save();

        $this->assess($attempt, $preset);

        if ($attempt->exists) {
            $attempt->save();
        }

        // Dispatch after scoring so listeners see the final risk assessment.
        Event::dispatch(new LoginAttemptRecorded($attempt));

        if ($attempt->isSuspicious()) {
            Event::dispatch(new SuspiciousLoginDetected($attempt));
            $this->runActions($attempt, $preset);
        }

        return $attempt;
    }

    public function recordFailedLogin(
        mixed $user = null,
        ?string $identifier = null,
        ?string $guard = null,
        ?Request $request = null,
        array $properties = []
    ): ?LoginAttempt {
        if (! $this->tableReady()) {
            return null;
        }

        $request = $request ?? (app()->bound('request') ? request() : null);
        $ip = $request?->ip();
        [$storedIp, $ipHash] = $this->storeIp($ip);

        $model = $this->model();
        $attempt = new $model;

        $attempt->fill([
            'guard' => $guard,
            'successful' => false,
            'blocked' => false,
            'identifier_hash' => $identifier ? hash('sha256', strtolower(trim((string) $identifier))) : null,
            'ip' => $storedIp,
            'ip_hash' => $ipHash,
            'user_agent' => $request?->userAgent(),
            'properties' => $properties ?: null,
        ]);

        if (is_object($user)) {
            $attempt->authenticatable()->associate($user);
        }

        $attempt->rawIp = $ip;
        $attempt->created_at = now();
        $attempt->save();

        Event::dispatch(new LoginAttemptRecorded($attempt));

        return $attempt;
    }

    /**
     * Whether the same user already has a successful attempt within the
     * configured dedupe window. Guards against duplicate Login events from
     * double submissions or multiple guards in one flow.
     */
    public function hasRecentSuccessfulLogin(
        mixed $user,
        ?string $guard = null,
        ?int $seconds = null
    ): bool {
        if (! is_object($user) || ! $this->tableReady()) {
            return false;
        }

        $seconds ??= (int) config('geolocation.login_security.dedupe_seconds', 2);

        if ($seconds <= 0) {
            return false;
        }

        $model = $this->model();

        return $model::query()
            ->where('successful', true)
            ->where('blocked', false)
            ->where('created_at', '>=', now()->subSeconds($seconds))
            ->when($guard !== null, fn ($query) => $query->where('guard', $guard))
            ->whereMorphedTo('authenticatable', $user)
            ->exists();
    }

    /**
     * Score an attempt without saving it or running actions.
     */
    public function assess(LoginAttempt $attempt, ?SecurityPreset $preset = null): LoginAttempt
    {
        $preset = $preset ?? $this->presetFor($attempt);

        if ($preset instanceof NonePreset) {
            $attempt->forceFill(['risk_score' => null, 'risk_level' => null, 'reasons' => null]);

            return $attempt;
        }

        $checks = $this->checksForPreset($preset);
        $options = config('geolocation.login_security.check_options', []);

        $score = 0;
        $reasons = [];

        foreach ($checks as $checkClass => $weight) {
            if ($weight === false || ! is_string($checkClass) || ! class_exists($checkClass)) {
                continue;
            }

            try {
                $check = app($checkClass);

                if (! $check instanceof SecurityCheck) {
                    continue;
                }

                $result = $check->check($attempt, is_array($options[$checkClass] ?? null) ? $options[$checkClass] : []);

                if ($result === null) {
                    continue;
                }

                $points = $result->scoreOverride ?? (int) $weight;
                $score += max(0, $points);
                $reasons[] = $result->toReason($checkClass, (int) $weight);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $score = min(100, $score);
        $thresholds = $preset->thresholds();

        $level = match (true) {
            $score >= (int) $thresholds['high'] => LoginAttempt::LEVEL_HIGH,
            $score >= (int) $thresholds['medium'] => LoginAttempt::LEVEL_MEDIUM,
            default => LoginAttempt::LEVEL_LOW,
        };

        $attempt->forceFill([
            'risk_score' => $score,
            'risk_level' => $level,
            'reasons' => $reasons ?: null,
        ]);

        return $attempt;
    }

    /**
     * Locate an IP using the configured provider or a privacy driver.
     */
    public function locate(string $ip): ?GeolocationDetails
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return null;
        }

        $isPublic = filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;

        if (! $isPublic) {
            return null;
        }

        if (array_key_exists($ip, $this->locations)) {
            return $this->locations[$ip];
        }

        $driver = config('geolocation.login_security.geolocation.driver', 'default');

        // `null` (or the string "null" from env) disables lookups.
        if ($driver === null || $driver === 'null') {
            return $this->locations[$ip] = null;
        }

        $ttl = (int) config('geolocation.login_security.geolocation.cache_ttl', 604800);

        try {
            // Cloudflare reads request headers, so caching by IP is unsafe.
            if ($driver === 'cloudflare') {
                $details = app('geolocation')->driver('cloudflare')->lookup($ip);
            } elseif ($driver === 'default') {
                $data = Cache::remember(
                    "geolocation:login-location:default:{$ip}",
                    $ttl,
                    fn () => app('geolocation')->lookup($ip)->toArray()
                );
                $details = new GeolocationDetails(is_array($data) ? $data : []);
            } else {
                $data = Cache::remember(
                    "geolocation:login-location:{$driver}:{$ip}",
                    $ttl,
                    fn () => app('geolocation')->driver($driver)->lookup($ip)->toArray()
                );
                $details = new GeolocationDetails(is_array($data) ? $data : []);
            }

            return $this->locations[$ip] = $details;
        } catch (\Throwable $e) {
            report($e);

            return $this->locations[$ip] = null;
        }
    }

    public function presetFor(LoginAttempt $attempt): SecurityPreset
    {
        $preset = null;

        if ($this->presetResolver) {
            $preset = ($this->presetResolver)($attempt);
        }

        if (is_string($preset) && class_exists($preset)) {
            $preset = app($preset);
        }

        if (! $preset instanceof SecurityPreset) {
            $class = config('geolocation.login_security.preset', DefaultPreset::class);
            $preset = class_exists($class) ? app($class) : new DefaultPreset;
        }

        if (! $preset instanceof SecurityPreset) {
            $preset = new DefaultPreset;
        }

        return $preset->forAttempt($attempt);
    }

    /**
     * @return array<class-string, int|false>
     */
    protected function checksForPreset(SecurityPreset $preset): array
    {
        $checks = $preset->checks();

        foreach ((array) config('geolocation.login_security.custom_checks', []) as $key => $value) {
            if (is_int($key)) {
                $checks[$value] ??= 20;
            } else {
                $checks[$key] = $value;
            }
        }

        return $checks;
    }

    protected function runActions(LoginAttempt $attempt, SecurityPreset $preset): void
    {
        $actions = $attempt->isHighRisk() ? $preset->onHighRisk() : $preset->onMediumRisk();

        foreach ($actions as $action) {
            try {
                $instance = is_string($action) ? app($action) : $action;

                if ($instance instanceof SecurityAction) {
                    $instance->handle($attempt);
                }
            } catch (ValidationException $e) {
                // Blocking is intentional: propagate it so the login request
                // is rejected instead of silently continuing authenticated.
                throw $e;
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    protected function fingerprinter(): DeviceFingerprinter
    {
        $class = config('geolocation.login_security.device_fingerprinter', UserAgentFingerprinter::class);

        $instance = class_exists($class) ? app($class) : new UserAgentFingerprinter;

        return $instance instanceof DeviceFingerprinter ? $instance : new UserAgentFingerprinter;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    protected function storeIp(?string $ip): array
    {
        if (! $ip || ! filter_var($ip, FILTER_VALIDATE_IP)) {
            return [null, null];
        }

        if (! config('geolocation.user_trait.store_ip', true)) {
            return [null, null];
        }

        $mode = config('geolocation.user_trait.anonymization_mode', 'partial');

        if ($mode === 'full') {
            return [null, null];
        }

        $stored = $mode === 'none'
            ? $ip
            : app(IpAnonymizer::class)->mask($ip);

        return [$stored, hash('sha256', $ip)];
    }

    /**
     * @return class-string<LoginAttempt>
     */
    protected function model(): string
    {
        return LoginAttempt::resolveModel();
    }

    /**
     * Never break logins on an app that upgraded the code before migrating.
     */
    public function tableReady(): bool
    {
        if ($this->tableReady !== null) {
            return $this->tableReady;
        }

        try {
            $class = $this->model();
            $this->tableReady = Schema::hasTable((new $class)->getTable());
        } catch (\Throwable $e) {
            $this->tableReady = false;
        }

        if (! $this->tableReady) {
            try {
                $shouldLog = Cache::add(
                    'geolocation:login-security:missing-table',
                    true,
                    now()->addHour()
                );
            } catch (\Throwable) {
                $shouldLog = true;
            }

            if ($shouldLog) {
                Log::warning(
                    'Geolocation login security is enabled but the login_attempts table is missing. '.
                    'Run: php artisan vendor:publish --tag=geolocation-migrations && php artisan migrate'
                );
            }
        }

        return $this->tableReady;
    }

    /**
     * Forget the cached table check (useful after migrations in tests).
     */
    public function forgetTableCheck(): void
    {
        $this->tableReady = null;
    }
}
