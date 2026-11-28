<?php

use Bkhim\Geolocation\Models\LoginAttempt;

beforeEach(function () {
    createLoginAttemptsTable();
});

afterEach(function () {
    dropLoginAttemptsTable();
});

it('casts attributes and reports suspicion', function () {
    $attempt = makeAttempt(makeLoginUser(), [
        'risk_score' => 65,
        'risk_level' => LoginAttempt::LEVEL_MEDIUM,
        'reasons' => [['check' => 'X', 'score' => 65, 'reason' => 'New country']],
        'properties' => ['foo' => 'bar'],
    ]);

    expect($attempt->risk_score)->toBe(65)
        ->and($attempt->isSuspicious())->toBeTrue()
        ->and($attempt->isHighRisk())->toBeFalse()
        ->and($attempt->reasonMessages())->toBe(['New country'])
        ->and($attempt->properties)->toBe(['foo' => 'bar']);
});

it('scopes successful and suspicious attempts', function () {
    $user = makeLoginUser();

    makeAttempt($user, ['successful' => true, 'risk_level' => LoginAttempt::LEVEL_LOW]);
    makeAttempt($user, ['successful' => true, 'risk_level' => LoginAttempt::LEVEL_HIGH]);
    makeAttempt($user, ['successful' => false]);

    expect(LoginAttempt::successful()->count())->toBe(2)
        ->and(LoginAttempt::suspicious()->count())->toBe(1);
});

it('prunes old attempts by configured age', function () {
    $user = makeLoginUser();

    makeAttempt($user, ['created_at' => now()->subDays(400)]);
    makeAttempt($user, ['created_at' => now()->subDays(10)]);

    config(['geolocation.login_security.prune_after_days' => 365]);

    expect((new LoginAttempt)->prunable()->count())->toBe(1);
});
