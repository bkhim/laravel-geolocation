<?php

use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Security\CheckResult;
use Bkhim\Geolocation\Contracts\SecurityCheck;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    createLoginAttemptsTable();
});

afterEach(function () {
    dropLoginAttemptsTable();
});

it('records a successful login, scores it and dispatches events', function () {
    config([
        'geolocation.login_security.geolocation.driver' => 'null',
        'geolocation.login_security.checks' => [],
        'geolocation.login_security.custom_checks' => [AlwaysFlagCheck::class => 100],
        'geolocation.login_security.actions' => ['medium' => [], 'high' => []],
        'geolocation.login_security.thresholds' => ['medium' => 40, 'high' => 70],
    ]);

    Event::fake([\Bkhim\Geolocation\Events\LoginAttemptRecorded::class, \Bkhim\Geolocation\Events\SuspiciousLoginDetected::class]);

    $request = requestWith('8.8.8.8', 'Mozilla/5.0 Test');
    $user = makeLoginUser();

    $attempt = app(\Bkhim\Geolocation\Services\LoginSecurityManager::class)
        ->recordSuccessfulLogin($user, 'web', $request);

    expect($attempt)->toBeInstanceOf(LoginAttempt::class)
        ->and($attempt->successful)->toBeTrue()
        ->and($attempt->risk_score)->toBe(100)
        ->and($attempt->risk_level)->toBe(LoginAttempt::LEVEL_HIGH)
        ->and($attempt->isSuspicious())->toBeTrue()
        ->and($attempt->reasonMessages())->toContain('Always flags');

    Event::assertDispatched(
        \Bkhim\Geolocation\Events\LoginAttemptRecorded::class,
        fn ($event) => $event->loginAttempt->risk_score === 100
            && $event->loginAttempt->risk_level === LoginAttempt::LEVEL_HIGH
    );
    Event::assertDispatched(\Bkhim\Geolocation\Events\SuspiciousLoginDetected::class);
});

it('records a failed login with a hashed identifier and no score', function () {
    config(['geolocation.login_security.geolocation.driver' => 'null']);

    $attempt = app(\Bkhim\Geolocation\Services\LoginSecurityManager::class)
        ->recordFailedLogin(null, 'User@Example.com', 'web', requestWith('1.2.3.4'));

    expect($attempt->successful)->toBeFalse()
        ->and($attempt->identifier_hash)->toBe(hash('sha256', 'user@example.com'))
        ->and($attempt->risk_score)->toBeNull()
        ->and($attempt->ip_hash)->toBe(hash('sha256', '1.2.3.4'));
});

it('runs configured actions for the resulting risk level', function () {
    RecordingAction::$handled = [];

    config([
        'geolocation.login_security.geolocation.driver' => 'null',
        'geolocation.login_security.checks' => [],
        'geolocation.login_security.custom_checks' => [AlwaysFlagCheck::class => 100],
        'geolocation.login_security.actions' => [
            'medium' => [RecordingAction::class],
            'high' => [RecordingAction::class],
        ],
    ]);

    app(\Bkhim\Geolocation\Services\LoginSecurityManager::class)
        ->recordSuccessfulLogin(makeLoginUser(), 'web', requestWith('8.8.8.8'));

    expect(RecordingAction::$handled)->toHaveCount(1);
});

it('does not save or act when assessing an attempt', function () {
    RecordingAction::$handled = [];

    config([
        'geolocation.login_security.checks' => [],
        'geolocation.login_security.custom_checks' => [AlwaysFlagCheck::class => 60],
        'geolocation.login_security.actions' => ['medium' => [RecordingAction::class], 'high' => []],
        'geolocation.login_security.thresholds' => ['medium' => 40, 'high' => 70],
    ]);

    $attempt = new LoginAttempt([
        'successful' => true,
        'ip' => '8.8.8.8',
        'created_at' => now(),
    ]);

    app(\Bkhim\Geolocation\Services\LoginSecurityManager::class)->assess($attempt);

    expect($attempt->exists)->toBeFalse()
        ->and($attempt->risk_score)->toBe(60)
        ->and($attempt->risk_level)->toBe(LoginAttempt::LEVEL_MEDIUM)
        ->and(RecordingAction::$handled)->toBe([])
        ->and(LoginAttempt::query()->count())->toBe(0);
});

it('skips scoring and actions with the NonePreset', function () {
    config([
        'geolocation.login_security.preset' => \Bkhim\Geolocation\Presets\NonePreset::class,
        'geolocation.login_security.geolocation.driver' => 'null',
        'geolocation.login_security.custom_checks' => [AlwaysFlagCheck::class => 100],
    ]);

    $attempt = app(\Bkhim\Geolocation\Services\LoginSecurityManager::class)
        ->recordSuccessfulLogin(makeLoginUser(), 'web', requestWith('8.8.8.8'));

    expect($attempt->risk_score)->toBeNull()
        ->and($attempt->risk_level)->toBeNull()
        ->and($attempt->reasons)->toBeNull();
});

it('records only with NonePreset, without a location lookup or fingerprint', function () {
    RecordingFingerprinter::$calls = 0;

    Cache::flush();
    Http::fake();

    config([
        'geolocation.login_security.preset' => \Bkhim\Geolocation\Presets\NonePreset::class,
        'geolocation.login_security.geolocation.driver' => 'ipapi',
        'geolocation.login_security.device_fingerprinter' => RecordingFingerprinter::class,
    ]);

    $attempt = app(\Bkhim\Geolocation\Services\LoginSecurityManager::class)
        ->recordSuccessfulLogin(makeLoginUser(), 'web', requestWith('8.8.8.8'));

    expect($attempt->risk_score)->toBeNull()
        ->and($attempt->country_code)->toBeNull()
        ->and($attempt->device_fingerprint)->toBeNull()
        ->and(RecordingFingerprinter::$calls)->toBe(0);

    Http::assertNothingSent();
});

it('chooses a preset per attempt', function () {
    config(['geolocation.login_security.geolocation.driver' => 'null']);

    $manager = app(\Bkhim\Geolocation\Services\LoginSecurityManager::class);
    $manager->determinePresetUsing(fn () => \Bkhim\Geolocation\Presets\NonePreset::class);

    $attempt = $manager->recordSuccessfulLogin(makeLoginUser(), 'web', requestWith('8.8.8.8'));

    expect($attempt->risk_score)->toBeNull();
});

it('caps the score at 100', function () {
    config([
        'geolocation.login_security.geolocation.driver' => 'null',
        'geolocation.login_security.checks' => [],
        'geolocation.login_security.custom_checks' => [
            AlwaysFlagCheck::class => 80,
            AlwaysFlagTwoCheck::class => 80,
        ],
        'geolocation.login_security.actions' => ['medium' => [], 'high' => []],
    ]);

    $attempt = app(\Bkhim\Geolocation\Services\LoginSecurityManager::class)
        ->recordSuccessfulLogin(makeLoginUser(), 'web', requestWith('8.8.8.8'));

    expect($attempt->risk_score)->toBe(100);
});

it('does nothing when the attempts table is missing', function () {
    dropLoginAttemptsTable();

    $manager = app(\Bkhim\Geolocation\Services\LoginSecurityManager::class);
    $manager->forgetTableCheck();

    expect($manager->recordSuccessfulLogin(makeLoginUser(), 'web', requestWith('8.8.8.8')))->toBeNull();
});

class RecordingFingerprinter implements \Bkhim\Geolocation\Contracts\DeviceFingerprinter
{
    public static int $calls = 0;

    public function fingerprint(?\Illuminate\Http\Request $request = null): string
    {
        static::$calls++;

        return str_repeat('a', 64);
    }
}
