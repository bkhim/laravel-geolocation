<?php

namespace Bkhim\Geolocation\Facades;

use Bkhim\Geolocation\Services\LoginSecurityManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static bool enabled()
 * @method static bool autoRecord()
 * @method static void determinePresetUsing(\Closure $resolver)
 * @method static \Bkhim\Geolocation\Models\LoginAttempt|null recordSuccessfulLogin(mixed $user, ?string $guard = null, ?\Illuminate\Http\Request $request = null, array $properties = [])
 * @method static \Bkhim\Geolocation\Models\LoginAttempt|null recordFailedLogin(mixed $user = null, ?string $identifier = null, ?string $guard = null, ?\Illuminate\Http\Request $request = null, array $properties = [])
 * @method static \Bkhim\Geolocation\Models\LoginAttempt assess(\Bkhim\Geolocation\Models\LoginAttempt $attempt, ?\Bkhim\Geolocation\Contracts\SecurityPreset $preset = null)
 * @method static \Bkhim\Geolocation\GeolocationDetails|null locate(string $ip)
 * @method static \Bkhim\Geolocation\Contracts\SecurityPreset presetFor(\Bkhim\Geolocation\Models\LoginAttempt $attempt)
 */
class LoginSecurity extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return LoginSecurityManager::class;
    }
}
