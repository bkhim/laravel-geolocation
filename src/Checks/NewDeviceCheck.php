<?php

namespace Bkhim\Geolocation\Checks;

use Bkhim\Geolocation\Contracts\SecurityCheck;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Security\AttemptHistory;
use Bkhim\Geolocation\Security\CheckResult;

class NewDeviceCheck implements SecurityCheck
{
    public function __construct(protected AttemptHistory $history) {}

    public function check(LoginAttempt $attempt, array $options = []): ?CheckResult
    {
        if (! $attempt->device_fingerprint) {
            return null;
        }

        // The first ever login is never "new".
        if ($this->history->isFirstSuccessfulLogin($attempt)) {
            return null;
        }

        if ($this->history->hasDevice($attempt)) {
            return null;
        }

        return CheckResult::make('Login from a new device');
    }
}
