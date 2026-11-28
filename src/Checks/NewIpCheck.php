<?php

namespace Bkhim\Geolocation\Checks;

use Bkhim\Geolocation\Contracts\SecurityCheck;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Security\AttemptHistory;
use Bkhim\Geolocation\Security\CheckResult;

class NewIpCheck implements SecurityCheck
{
    public function __construct(protected AttemptHistory $history) {}

    public function check(LoginAttempt $attempt, array $options = []): ?CheckResult
    {
        if (! $attempt->ip_hash) {
            return null;
        }

        if ($this->history->isFirstSuccessfulLogin($attempt)) {
            return null;
        }

        if ($this->history->hasIp($attempt)) {
            return null;
        }

        return CheckResult::make('Login from a new IP address ('.$attempt->ip.')');
    }
}
