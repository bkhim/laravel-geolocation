<?php

namespace Bkhim\Geolocation\Checks;

use Bkhim\Geolocation\Contracts\SecurityCheck;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Security\CheckResult;
use Bkhim\Geolocation\Services\IpReputation\IpReputationManager;

class IpReputationCheck implements SecurityCheck
{
    public function __construct(protected IpReputationManager $reputation) {}

    public function check(LoginAttempt $attempt, array $options = []): ?CheckResult
    {
        $ip = $attempt->ipAddress();

        if (! $ip) {
            return null;
        }

        if (! $this->reputation->isThreat($ip)) {
            return null;
        }

        return CheckResult::make(
            'IP address has a bad reputation',
            context: ['reputation' => $this->reputation->details($ip)]
        );
    }
}
