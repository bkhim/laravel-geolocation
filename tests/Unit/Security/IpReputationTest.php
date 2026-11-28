<?php

use Bkhim\Geolocation\Services\IpReputation\IpReputationManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Cache::flush();
});

it('returns false with the null driver', function () {
    config(['geolocation.login_security.ip_reputation.driver' => 'null']);

    expect(app(IpReputationManager::class)->isThreat('1.2.3.4'))->toBeFalse();
});

it('detects tor exit nodes and caches the list', function () {
    config([
        'geolocation.login_security.ip_reputation.driver' => 'tor',
        'geolocation.login_security.ip_reputation.tor.list_url' => 'https://tor.test/list',
        'geolocation.login_security.ip_reputation.cache_ttl' => 3600,
    ]);

    Http::fake(['tor.test/*' => Http::response("1.2.3.4\n5.6.7.8\n")]);

    $manager = app(IpReputationManager::class);

    expect($manager->isThreat('1.2.3.4'))->toBeTrue()
        ->and($manager->isThreat('9.9.9.9'))->toBeFalse()
        ->and($manager->details('1.2.3.4')['tor'])->toBeTrue();

    // The list is cached, so only one HTTP request is made.
    Http::assertSentCount(1);
});

it('uses abuseipdb through the threat intelligence service', function () {
    config([
        'geolocation.login_security.ip_reputation.driver' => 'abuseipdb',
        'geolocation.threat_intelligence.abuseipdb_api_key' => 'test',
        'geolocation.threat_intelligence.min_confidence_score' => 50,
    ]);

    Cache::flush();
    Http::fake([
        'api.abuseipdb.com/*' => Http::response(['data' => ['abuseConfidenceScore' => 90]]),
    ]);

    expect(app(IpReputationManager::class)->isThreat('1.2.3.4'))->toBeTrue();
});
