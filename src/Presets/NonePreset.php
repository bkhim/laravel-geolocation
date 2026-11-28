<?php

namespace Bkhim\Geolocation\Presets;

use Bkhim\Geolocation\Models\LoginAttempt;

/**
 * Only records attempts: no checks, no scoring, no actions.
 */
class NonePreset extends DefaultPreset
{
    public function checks(): array
    {
        return [];
    }

    public function onMediumRisk(): array
    {
        return [];
    }

    public function onHighRisk(): array
    {
        return [];
    }

    public function forAttempt(LoginAttempt $attempt): static
    {
        return $this;
    }
}
