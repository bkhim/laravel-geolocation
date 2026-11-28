<?php

namespace Bkhim\Geolocation\Services\IpReputation;

use Bkhim\Geolocation\Contracts\IpReputationDriver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Matches IPs against the public Tor bulk exit list. No API key required.
 */
class TorIpReputationDriver implements IpReputationDriver
{
    public function isThreat(string $ip): bool
    {
        return in_array($ip, $this->exitNodes(), true);
    }

    public function details(string $ip): ?array
    {
        return ['tor' => $this->isThreat($ip)];
    }

    /**
     * @return array<int, string>
     */
    protected function exitNodes(): array
    {
        return Cache::remember('geolocation:tor-exit-list', 60 * 60 * 6, function () {
            try {
                $url = config(
                    'geolocation.login_security.ip_reputation.tor.list_url',
                    'https://check.torproject.org/torbulkexitlist'
                );

                $response = Http::timeout(10)->get($url);

                if (! $response->successful()) {
                    return [];
                }

                return array_values(array_filter(array_map(
                    'trim',
                    preg_split('/\R/', $response->body()) ?: []
                )));
            } catch (\Throwable $e) {
                report($e);

                return [];
            }
        });
    }
}
