<?php

use Bkhim\Geolocation\Checks\CountryCheck;
use Bkhim\Geolocation\Checks\CredentialStuffingCheck;
use Bkhim\Geolocation\Checks\FailedAttemptsCheck;
use Bkhim\Geolocation\Checks\ImpossibleTravelCheck;
use Bkhim\Geolocation\Checks\IpReputationCheck;
use Bkhim\Geolocation\Checks\MultipleCountriesCheck;
use Bkhim\Geolocation\Checks\NewCountryCheck;
use Bkhim\Geolocation\Checks\NewDeviceCheck;
use Bkhim\Geolocation\Checks\NewIpCheck;
use Bkhim\Geolocation\Checks\SuspiciousUserAgentCheck;
use Bkhim\Geolocation\Checks\UnusualTimeCheck;
use Bkhim\Geolocation\Contracts\SecurityCheck;
use Bkhim\Geolocation\Models\LoginAttempt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    createLoginAttemptsTable();
    Cache::flush();
});

afterEach(function () {
    Carbon::setTestNow();
    dropLoginAttemptsTable();
});

function runCheck(string $check, LoginAttempt $attempt, array $options = []): ?\Bkhim\Geolocation\Security\CheckResult
{
    /** @var SecurityCheck $instance */
    $instance = app($check);

    return $instance->check($attempt, $options);
}

it('flags a new device only after the first login', function () {
    $user = makeLoginUser();

    makeAttempt($user, ['device_fingerprint' => 'old', 'created_at' => now()->subDay()]);

    $same = makeAttempt($user, ['device_fingerprint' => 'old']);
    expect(runCheck(NewDeviceCheck::class, $same))->toBeNull();

    $new = makeAttempt($user, ['device_fingerprint' => 'new']);
    expect(runCheck(NewDeviceCheck::class, $new))->not->toBeNull();

    $firstUser = makeLoginUser();
    $first = makeAttempt($firstUser, ['device_fingerprint' => 'first']);
    expect(runCheck(NewDeviceCheck::class, $first))->toBeNull();
});

it('flags a new ip address', function () {
    $user = makeLoginUser();
    makeAttempt($user, ['ip_hash' => hash('sha256', '8.8.8.8'), 'created_at' => now()->subDay()]);

    $new = makeAttempt($user, ['ip_hash' => hash('sha256', '9.9.9.9'), 'ip' => '9.9.9.9']);
    expect(runCheck(NewIpCheck::class, $new))->not->toBeNull();

    $known = makeAttempt($user, ['ip_hash' => hash('sha256', '8.8.8.8')]);
    expect(runCheck(NewIpCheck::class, $known))->toBeNull();
});

it('flags a new country', function () {
    $user = makeLoginUser();
    makeAttempt($user, ['country_code' => 'US', 'created_at' => now()->subDay()]);

    $new = makeAttempt($user, ['country_code' => 'DE']);
    expect(runCheck(NewCountryCheck::class, $new))->not->toBeNull();

    $known = makeAttempt($user, ['country_code' => 'US']);
    expect(runCheck(NewCountryCheck::class, $known))->toBeNull();
});

it('flags logins from another country within the window', function () {
    $user = makeLoginUser();
    makeAttempt($user, ['country_code' => 'US', 'created_at' => now()->subMinutes(30)]);

    $current = makeAttempt($user, ['country_code' => 'DE']);
    expect(runCheck(MultipleCountriesCheck::class, $current))->not->toBeNull();

    $old = makeUserWithOldCountry();
    $current = makeAttempt($old, ['country_code' => 'DE']);
    expect(runCheck(MultipleCountriesCheck::class, $current))->toBeNull();
});

function makeUserWithOldCountry(): LoginSecurityTestUser
{
    $user = makeLoginUser();
    makeAttempt($user, ['country_code' => 'US', 'created_at' => now()->subHours(3)]);

    return $user;
}

it('detects impossible travel beyond the max speed', function () {
    $user = makeLoginUser();

    // New York -> Los Angeles (≈3936 km) in one hour.
    makeAttempt($user, [
        'latitude' => 40.7128,
        'longitude' => -74.0060,
        'created_at' => now()->subHour(),
    ]);

    $la = makeAttempt($user, [
        'latitude' => 34.0522,
        'longitude' => -118.2437,
    ]);

    expect(runCheck(ImpossibleTravelCheck::class, $la, ['max_speed' => 1000]))->not->toBeNull();

    $slowUser = makeLoginUser();
    makeAttempt($slowUser, [
        'latitude' => 40.7128,
        'longitude' => -74.0060,
        'created_at' => now()->subHours(10),
    ]);
    $slow = makeAttempt($slowUser, ['latitude' => 34.0522, 'longitude' => -118.2437]);

    expect(runCheck(ImpossibleTravelCheck::class, $slow, ['max_speed' => 1000]))->toBeNull();
});

it('enforces allowed and blocked countries', function () {
    $user = makeLoginUser();
    $attempt = makeAttempt($user, ['country_code' => 'DE']);

    expect(runCheck(CountryCheck::class, $attempt, ['allow' => ['US']]))->not->toBeNull()
        ->and(runCheck(CountryCheck::class, $attempt, ['block' => ['DE']]))->not->toBeNull()
        ->and(runCheck(CountryCheck::class, $attempt, ['allow' => ['DE']]))->toBeNull();
});

it('flags repeated failed attempts for the same account', function () {
    $user = makeLoginUser();
    $hash = hash('sha256', 'user@example.com');

    for ($i = 0; $i < 5; $i++) {
        makeAttempt($user, [
            'successful' => false,
            'identifier_hash' => $hash,
            'created_at' => now()->subMinutes(5),
        ]);
    }

    $current = makeAttempt($user, ['identifier_hash' => $hash]);

    expect(runCheck(FailedAttemptsCheck::class, $current, ['max_failures' => 5, 'window_minutes' => 15]))->not->toBeNull();
});

it('flags credential stuffing from one ip across accounts', function () {
    $ipHash = hash('sha256', '1.2.3.4');

    for ($i = 0; $i < 5; $i++) {
        makeAttempt(null, [
            'successful' => false,
            'identifier_hash' => hash('sha256', "victim{$i}@example.com"),
            'ip_hash' => $ipHash,
            'created_at' => now()->subMinutes(5),
        ]);
    }

    $current = makeAttempt(null, ['identifier_hash' => hash('sha256', 'last@example.com'), 'ip_hash' => $ipHash]);

    expect(runCheck(CredentialStuffingCheck::class, $current, ['max_accounts' => 5, 'window_minutes' => 15]))->not->toBeNull();
});

it('flags logins at an unusual hour', function () {
    Carbon::setTestNow('2026-11-28 03:00:00');
    $user = makeLoginUser();

    for ($day = 1; $day <= 6; $day++) {
        makeAttempt($user, [
            'created_at' => now()->subDays($day)->setTime(9, 0),
        ]);
    }

    $current = makeAttempt($user);

    expect(runCheck(UnusualTimeCheck::class, $current, ['min_history' => 5, 'tolerance_hours' => 1]))->not->toBeNull();

    Carbon::setTestNow('2026-11-28 09:30:00');
    $normal = makeAttempt($user);

    expect(runCheck(UnusualTimeCheck::class, $normal, ['min_history' => 5, 'tolerance_hours' => 1]))->toBeNull();
});

it('flags empty and scripted user agents', function () {
    $user = makeLoginUser();

    expect(runCheck(SuspiciousUserAgentCheck::class, makeAttempt($user, ['user_agent' => ''])))->not->toBeNull()
        ->and(runCheck(SuspiciousUserAgentCheck::class, makeAttempt($user, ['user_agent' => 'curl/7.88.1'])))->not->toBeNull()
        ->and(runCheck(SuspiciousUserAgentCheck::class, makeAttempt($user, ['user_agent' => 'Mozilla/5.0 (Macintosh) AppleWebKit/537.36'])))->toBeNull();
});

it('flags ips on the tor exit list', function () {
    config([
        'geolocation.login_security.ip_reputation.driver' => 'tor',
        'geolocation.login_security.ip_reputation.tor.list_url' => 'https://tor.test/list',
    ]);

    Http::fake([
        'tor.test/*' => Http::response("1.2.3.4\n5.6.7.8\n"),
    ]);

    $user = makeLoginUser();

    expect(runCheck(IpReputationCheck::class, makeAttempt($user, ['ip' => '1.2.3.4'])))->not->toBeNull()
        ->and(runCheck(IpReputationCheck::class, makeAttempt($user, ['ip' => '9.9.9.9'])))->toBeNull();
});

it('passes ip reputation when the driver is null', function () {
    config(['geolocation.login_security.ip_reputation.driver' => 'null']);

    $user = makeLoginUser();

    expect(runCheck(IpReputationCheck::class, makeAttempt($user, ['ip' => '1.2.3.4'])))->toBeNull();
});

it('uses the exact in-memory ip for reputation checks even when the stored ip is masked', function () {
    config([
        'geolocation.login_security.ip_reputation.driver' => 'tor',
        'geolocation.login_security.ip_reputation.tor.list_url' => 'https://tor.test/list',
    ]);

    Http::fake(['tor.test/*' => Http::response("1.2.3.4\n")]);

    $attempt = makeAttempt(makeLoginUser(), ['ip' => '1.2.3.0']);
    $attempt->rawIp = '1.2.3.4';

    expect(runCheck(IpReputationCheck::class, $attempt))->not->toBeNull();
});
