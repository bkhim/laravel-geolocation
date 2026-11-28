<?php

namespace Bkhim\Geolocation\Checks;

use Bkhim\Geolocation\Contracts\SecurityCheck;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Security\AttemptHistory;
use Bkhim\Geolocation\Security\CheckResult;

class MultipleCountriesCheck implements SecurityCheck
{
    public function __construct(protected AttemptHistory $history) {}

    public function check(LoginAttempt $attempt, array $options = []): ?CheckResult
    {
        $minutes = (int) ($options['window_minutes'] ?? 60);
        $others = $this->history->otherCountriesWithin($attempt, $minutes);

        if (empty($others)) {
            return null;
        }

        return CheckResult::make(
            'Login from '.$attempt->country_code.' shortly after '.implode(', ', $others),
            context: ['countries' => $others, 'window_minutes' => $minutes]
        );
    }
}
