<?php

use Bkhim\Geolocation\Actions\BlockLoginAction;
use Bkhim\Geolocation\Actions\LogAction;
use Bkhim\Geolocation\Actions\NotifyUserAction;
use Bkhim\Geolocation\Contracts\AuditLoggerInterface;
use Bkhim\Geolocation\Events\LoginBlocked;
use Bkhim\Geolocation\Mail\SuspiciousLoginMail;
use Bkhim\Geolocation\Models\LoginAttempt;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    createLoginAttemptsTable();
});

afterEach(function () {
    dropLoginAttemptsTable();
});

it('emails the account owner about a suspicious login', function () {
    Mail::fake();
    config(['geolocation.login_security.notify.enabled' => true]);

    $user = makeLoginUser();
    $attempt = makeAttempt($user, ['risk_score' => 80, 'risk_level' => LoginAttempt::LEVEL_HIGH]);

    (new NotifyUserAction)->handle($attempt);

    Mail::assertSent(SuspiciousLoginMail::class, fn ($mail) => $mail->hasTo($user->email));
});

it('does not send mail when notifications are disabled', function () {
    Mail::fake();
    config(['geolocation.login_security.notify.enabled' => false]);

    (new NotifyUserAction)->handle(makeAttempt(makeLoginUser()));

    Mail::assertNothingSent();
});

it('blocks the login, dispatches the event, and aborts the request', function () {
    Event::fake([LoginBlocked::class]);

    $guard = \Mockery::mock();
    $guard->shouldReceive('logout')->once();
    Auth::shouldReceive('guard')->andReturn($guard);

    $attempt = makeAttempt(makeLoginUser(), ['guard' => null]);

    expect(fn () => (new BlockLoginAction)->handle($attempt))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    expect($attempt->fresh()->blocked)->toBeTrue();
    Event::assertDispatched(LoginBlocked::class);
});

it('writes an audit log entry', function () {
    $logger = \Mockery::mock(AuditLoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(function ($event, $context) {
        return $event === 'Suspicious login' && $context['risk_level'] === LoginAttempt::LEVEL_HIGH;
    });
    app()->instance(AuditLoggerInterface::class, $logger);

    (new LogAction)->handle(makeAttempt(makeLoginUser(), [
        'risk_score' => 90,
        'risk_level' => LoginAttempt::LEVEL_HIGH,
        'reasons' => [['check' => 'X', 'score' => 90, 'reason' => 'Why']],
    ]));
});
