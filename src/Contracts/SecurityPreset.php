<?php

namespace Bkhim\Geolocation\Contracts;

use Bkhim\Geolocation\Models\LoginAttempt;

/**
 * Decides which checks run, the risk thresholds and the actions per level.
 */
interface SecurityPreset
{
    /**
     * @return array<class-string, int|false>  check class => score, or false to disable
     */
    public function checks(): array;

    /**
     * @return array{medium: int, high: int}
     */
    public function thresholds(): array;

    /**
     * @return array<int, class-string|SecurityAction>
     */
    public function onMediumRisk(): array;

    /**
     * @return array<int, class-string|SecurityAction>
     */
    public function onHighRisk(): array;

    /**
     * Build the preset for a given attempt (override per user/guard).
     */
    public function forAttempt(LoginAttempt $attempt): static;
}
