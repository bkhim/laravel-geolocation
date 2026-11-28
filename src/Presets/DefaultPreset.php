<?php

namespace Bkhim\Geolocation\Presets;

use Bkhim\Geolocation\Contracts\SecurityPreset;
use Bkhim\Geolocation\Models\LoginAttempt;

/**
 * Config-driven default: configured checks, thresholds and actions.
 */
class DefaultPreset implements SecurityPreset
{
    public function checks(): array
    {
        return config('geolocation.login_security.checks', []);
    }

    public function thresholds(): array
    {
        return [
            'medium' => (int) config('geolocation.login_security.thresholds.medium', 40),
            'high' => (int) config('geolocation.login_security.thresholds.high', 70),
        ];
    }

    public function onMediumRisk(): array
    {
        return config('geolocation.login_security.actions.medium', []);
    }

    public function onHighRisk(): array
    {
        return config('geolocation.login_security.actions.high', []);
    }

    public function forAttempt(LoginAttempt $attempt): static
    {
        return $this;
    }
}
