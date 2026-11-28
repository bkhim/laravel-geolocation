<?php

use Bkhim\Geolocation\Listeners\RecordAuthLoginAttempts;
use Bkhim\Geolocation\Models\LoginAttempt;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;

beforeEach(function () {
    createLoginAttemptsTable();

    config([
        'geolocation.login_security.enabled' => true,
        'geolocation.login_security.auto_record' => true,
        'geolocation.login_security.skip_remembered' => false,
        'geolocation.login_security.geolocation.driver' => 'null',
        'geolocation.login_security.checks' => [],
    ]);
});

afterEach(function () {
    dropLoginAttemptsTable();
});

it('records a login from Laravel auth events exactly once', function () {
    app()->instance('request', requestWith('8.8.8.8'));

    $user = makeLoginUser();
    $listener = app(RecordAuthLoginAttempts::class);

    $listener->handleLogin(new Login(user: $user, guard: 'web', remember: false));
    $listener->handleLogin(new Login(user: $user, guard: 'web', remember: false));

    expect(LoginAttempt::query()->where('successful', true)->count())->toBe(1);
});

it('records failed logins with the attempted identifier', function () {
    app()->instance('request', requestWith('1.2.3.4'));

    $listener = app(RecordAuthLoginAttempts::class);
    $listener->handleFailed(new Failed('web', null, ['email' => 'Victim@Example.com']));

    $attempt = LoginAttempt::query()->first();

    expect($attempt->successful)->toBeFalse()
        ->and($attempt->identifier_hash)->toBe(hash('sha256', 'victim@example.com'));
});

it('does nothing when login security is disabled', function () {
    config(['geolocation.login_security.enabled' => false]);
    app()->instance('request', requestWith('8.8.8.8'));

    $listener = app(RecordAuthLoginAttempts::class);
    $listener->handleLogin(new Login(user: makeLoginUser(), guard: 'web', remember: false));

    expect(LoginAttempt::query()->count())->toBe(0);
});

it('does nothing when auto recording is disabled', function () {
    config(['geolocation.login_security.auto_record' => false]);
    app()->instance('request', requestWith('8.8.8.8'));

    $listener = app(RecordAuthLoginAttempts::class);
    $listener->handleLogin(new Login(user: makeLoginUser(), guard: 'web', remember: false));

    expect(LoginAttempt::query()->count())->toBe(0);
});

it('dedupes duplicate successful records across requests', function () {
    config(['geolocation.login_security.dedupe_seconds' => 2]);

    $user = makeLoginUser();
    $listener = app(RecordAuthLoginAttempts::class);

    app()->instance('request', requestWith('8.8.8.8'));
    $listener->handleLogin(new Login(user: $user, guard: 'web', remember: false));

    app()->instance('request', requestWith('8.8.8.8'));
    $listener->handleLogin(new Login(user: $user, guard: 'web', remember: false));

    expect(LoginAttempt::query()->where('successful', true)->count())->toBe(1);
});

it('allows repeat successful records when dedupe is disabled', function () {
    config(['geolocation.login_security.dedupe_seconds' => 0]);

    $user = makeLoginUser();
    $listener = app(RecordAuthLoginAttempts::class);

    app()->instance('request', requestWith('8.8.8.8'));
    $listener->handleLogin(new Login(user: $user, guard: 'web', remember: false));

    app()->instance('request', requestWith('8.8.8.8'));
    $listener->handleLogin(new Login(user: $user, guard: 'web', remember: false));

    expect(LoginAttempt::query()->where('successful', true)->count())->toBe(2);
});

it('does not dedupe against a recently blocked attempt', function () {
    config(['geolocation.login_security.dedupe_seconds' => 2]);

    $user = makeLoginUser();
    makeAttempt($user, ['guard' => 'web', 'blocked' => true]);

    $listener = app(RecordAuthLoginAttempts::class);
    app()->instance('request', requestWith('8.8.8.8'));
    $listener->handleLogin(new Login(user: $user, guard: 'web', remember: false));

    expect(LoginAttempt::query()->where('successful', true)->count())->toBe(2);
});

it('never stores a password as the failed login identifier', function () {
    app()->instance('request', requestWith('1.2.3.4'));

    $listener = app(RecordAuthLoginAttempts::class);
    $listener->handleFailed(new Failed('web', null, ['password' => 'super-secret']));

    expect(LoginAttempt::query()->first()->identifier_hash)->toBeNull();
});

it('stores a recognised non-email identifier', function () {
    app()->instance('request', requestWith('1.2.3.4'));

    $listener = app(RecordAuthLoginAttempts::class);
    $listener->handleFailed(new Failed('web', null, ['phone' => '+32 470 12 34 56']));

    expect(LoginAttempt::query()->first()->identifier_hash)
        ->toBe(hash('sha256', '+32 470 12 34 56'));
});

it('does not break authentication when recording throws', function () {
    config(['geolocation.login_security.skip_remembered' => false]);

    $manager = Mockery::mock(\Bkhim\Geolocation\Services\LoginSecurityManager::class);
    $manager->shouldReceive('enabled')->andReturn(true);
    $manager->shouldReceive('autoRecord')->andReturn(true);
    $manager->shouldReceive('hasRecentSuccessfulLogin')->andReturn(false);
    $manager->shouldReceive('recordSuccessfulLogin')->andThrow(new RuntimeException('database unavailable'));

    $listener = new RecordAuthLoginAttempts($manager);

    $listener->handleLogin(new Login(user: makeLoginUser(), guard: 'web', remember: false));

    expect(true)->toBeTrue();
});
