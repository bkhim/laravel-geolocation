<?php

namespace Bkhim\Geolocation\Services\IpReputation;

use Bkhim\Geolocation\Contracts\IpReputationDriver;
use Illuminate\Support\Facades\Cache;

class IpReputationManager
{
    /** @var array<string, IpReputationDriver> */
    protected array $drivers = [];

    public function driver(?string $name = null): IpReputationDriver
    {
        $name = $name ?? config('geolocation.login_security.ip_reputation.driver', 'null');

        return $this->drivers[$name] ??= match ($name) {
            'tor' => app(TorIpReputationDriver::class),
            'abuseipdb' => app(AbuseIpdbReputationDriver::class),
            default => app(NullIpReputationDriver::class),
        };
    }

    public function isThreat(string $ip): bool
    {
        $driver = config('geolocation.login_security.ip_reputation.driver', 'null');

        if ($driver === 'null') {
            return false;
        }

        $ttl = (int) config('geolocation.login_security.ip_reputation.cache_ttl', 86400);

        return (bool) Cache::remember(
            "geolocation:ip-reputation:{$driver}:{$ip}",
            $ttl,
            fn () => $this->driver($driver)->isThreat($ip)
        );
    }

    public function details(string $ip): ?array
    {
        return $this->driver()->details($ip);
    }
}
