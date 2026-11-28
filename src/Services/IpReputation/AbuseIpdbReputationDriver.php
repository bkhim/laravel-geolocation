<?php

namespace Bkhim\Geolocation\Services\IpReputation;

use Bkhim\Geolocation\Contracts\IpReputationDriver;
use Bkhim\Geolocation\Services\ThreatIntelligenceService;

/**
 * Uses AbuseIPDB through the existing threat intelligence service.
 */
class AbuseIpdbReputationDriver implements IpReputationDriver
{
    public function __construct(protected ThreatIntelligenceService $threats) {}

    public function isThreat(string $ip): bool
    {
        return $this->threats->isThreat($ip);
    }

    public function details(string $ip): ?array
    {
        return $this->threats->getThreatDetails($ip);
    }
}
