<?php

use Bkhim\Geolocation\Actions\BlockLoginAction;
use Bkhim\Geolocation\Models\LoginAttempt;
use Illuminate\Auth\Authenticatable as AuthenticatableTrait;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    createLoginAttemptsTable();
    createAuthAttemptUsersTable();

    config([
        'auth.defaults.guard' => 'web',
        'auth.guards.web' => ['driver' => 'session', 'provider' => 'users'],
        'auth.providers.users' => ['driver' => 'eloquent', 'model' => AuthAttemptUser::class],
        'session.driver' => 'array',
        'geolocation.login_security.enabled' => true,
        'geolocation.login_security.auto_record' => true,
        'geolocation.login_security.skip_remembered' => false,
        'geolocation.login_security.geolocation.driver' => 'null',
        'geolocation.login_security.checks' => [],
        'geolocation.login_security.actions' => ['medium' => [], 'high' => []],
    ]);

    app()->instance('request', requestWith('8.8.8.8'));
});

afterEach(function () {
    Auth::forgetGuards();
    dropLoginAttemptsTable();
    Schema::dropIfExists('auth_attempt_users');
});

it('records a real Auth::attempt() login through the session guard', function () {
    $user = makeAuthAttemptUser();

    expect(Auth::attempt([
        'email' => $user->email,
        'password' => 'correct-password',
    ]))->toBeTrue();

    $attempt = LoginAttempt::query()->where('successful', true)->first();

    expect($attempt)->not->toBeNull()
        ->and($attempt->guard)->toBe('web')
        ->and($attempt->authenticatable_id)->toBe($user->getKey())
        ->and($attempt->authenticatable_type)->toBe(AuthAttemptUser::class)
        ->and($attempt->risk_level)->toBe(LoginAttempt::LEVEL_LOW);
});

it('does not record a failed Auth::attempt() without a password hash', function () {
    $user = makeAuthAttemptUser();

    expect(Auth::attempt([
        'email' => $user->email,
        'password' => 'wrong-password',
    ]))->toBeFalse();

    $attempt = LoginAttempt::query()->where('successful', false)->first();

    expect($attempt)->not->toBeNull()
        ->and($attempt->identifier_hash)->toBe(hash('sha256', strtolower($user->email)));
});

it('blocks a high-risk login through BlockLoginAction on the session guard', function () {
    config([
        'geolocation.login_security.custom_checks' => [AlwaysFlagCheck::class => 100],
        'geolocation.login_security.actions' => [
            'medium' => [],
            'high' => [BlockLoginAction::class],
        ],
    ]);

    $user = makeAuthAttemptUser();

    expect(fn () => Auth::attempt([
        'email' => $user->email,
        'password' => 'correct-password',
    ]))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and(Auth::check())->toBeFalse();

    expect(LoginAttempt::query()->latest('id')->first()->blocked)->toBeTrue();
});

it('uses log-only actions by default and sends no mail', function () {
    \Illuminate\Support\Facades\Mail::fake();

    config([
        'geolocation.login_security.actions' => null,
        'geolocation.login_security.custom_checks' => [AlwaysFlagCheck::class => 100],
    ]);

    // Pull the packaged defaults back after the null override.
    $defaults = require dirname(__DIR__, 3).'/config/geolocation.php';
    config(['geolocation.login_security.actions' => $defaults['login_security']['actions']]);

    $user = makeAuthAttemptUser();

    expect(Auth::attempt([
        'email' => $user->email,
        'password' => 'correct-password',
    ]))->toBeTrue();

    \Illuminate\Support\Facades\Mail::assertNothingSent();
    expect(LoginAttempt::query()->latest('id')->first()->isHighRisk())->toBeTrue();
});

class AuthAttemptUser extends Model implements AuthenticatableContract
{
    use AuthenticatableTrait;

    protected $table = 'auth_attempt_users';

    protected $fillable = ['name', 'email', 'password', 'remember_token'];

    public function getAuthPassword(): string
    {
        return $this->password;
    }
}

function createAuthAttemptUsersTable(): void
{
    if (Schema::hasTable('auth_attempt_users')) {
        return;
    }

    Schema::create('auth_attempt_users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password');
        $table->rememberToken();
        $table->timestamps();
    });
}

function makeAuthAttemptUser(): AuthAttemptUser
{
    return AuthAttemptUser::create([
        'name' => 'Auth Test',
        'email' => 'auth-'.uniqid().'@example.com',
        'password' => Hash::make('correct-password'),
    ]);
}
