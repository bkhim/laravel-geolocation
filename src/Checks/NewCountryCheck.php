<?php

namespace Bkhim\Geolocation\Checks;

use Bkhim\Geolocation\Contracts\SecurityCheck;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Security\AttemptHistory;
use Bkhim\Geolocation\Security\CheckResult;

class NewCountryCheck implements SecurityCheck
{
    public function __construct(protected AttemptHistory $history) {}

    public function check(LoginAttempt $attempt, array $options = []): ?CheckResult
    {
        if (! $attempt->country_code) {
            return null;
        }

        if ($this->history->isFirstSuccessfulLogin($attempt)) {
            return null;
        }

        if ($this->history->hasCountry($attempt)) {
            return null;
        }

        return CheckResult::make('Login from a new country ('.$attempt->country_code.')');
    }
}
