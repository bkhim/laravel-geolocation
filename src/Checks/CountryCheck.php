<?php

namespace Bkhim\Geolocation\Checks;

use Bkhim\Geolocation\Contracts\SecurityCheck;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Security\CheckResult;

class CountryCheck implements SecurityCheck
{
    public function check(LoginAttempt $attempt, array $options = []): ?CheckResult
    {
        if (! $attempt->country_code) {
            return null;
        }

        $country = strtoupper($attempt->country_code);
        $allow = array_map('strtoupper', $options['allow'] ?? []);
        $block = array_map('strtoupper', $options['block'] ?? []);

        if (in_array($country, $block, true)) {
            return CheckResult::make("Login from blocked country ({$country})");
        }

        if (! empty($allow) && ! in_array($country, $allow, true)) {
            return CheckResult::make("Login from country outside the allow list ({$country})");
        }

        return null;
    }
}
