<?php

namespace Bkhim\Geolocation\Services\IpReputation;

use Bkhim\Geolocation\Contracts\IpReputationDriver;

class NullIpReputationDriver implements IpReputationDriver
{
    public function isThreat(string $ip): bool
    {
        return false;
    }

    public function details(string $ip): ?array
    {
        return null;
    }
}
