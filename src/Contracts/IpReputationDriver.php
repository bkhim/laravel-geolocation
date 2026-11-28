<?php

namespace Bkhim\Geolocation\Contracts;

/**
 * Answers whether an IP is known to be abusive (Tor, abuse reports, ...).
 */
interface IpReputationDriver
{
    public function isThreat(string $ip): bool;

    /**
     * Optional detail for audit/logging.
     *
     * @return array<string, mixed>|null
     */
    public function details(string $ip): ?array;
}
