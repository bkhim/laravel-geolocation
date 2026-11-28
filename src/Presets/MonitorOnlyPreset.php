<?php

namespace Bkhim\Geolocation\Presets;

/**
 * Runs the default checks and stores results, but never takes action.
 */
class MonitorOnlyPreset extends DefaultPreset
{
    public function onMediumRisk(): array
    {
        return [];
    }

    public function onHighRisk(): array
    {
        return [];
    }
}
