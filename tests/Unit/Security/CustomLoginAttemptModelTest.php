<?php

use Bkhim\Geolocation\Checks\NewDeviceCheck;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Security\AttemptHistory;
use Bkhim\Geolocation\Services\LoginSecurityManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config([
        'geolocation.login_security.model' => CustomLoginAttempt::class,
        'geolocation.login_security.geolocation.driver' => 'null',
        'geolocation.login_security.checks' => [],
        'geolocation.login_security.actions' => ['medium' => [], 'high' => []],
    ]);

    Schema::dropIfExists('geolocation_login_attempts');
    Schema::dropIfExists('custom_geolocation_login_attempts');
    createCustomLoginAttemptsTable();

    if (! Schema::hasTable('user_login_locations')) {
        Schema::create('user_login_locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->timestamp('occurred_at')->nullable();
            $table->timestamps();
        });
    }

    if (! Schema::hasTable('geolocation_ip_blocklist')) {
        Schema::create('geolocation_ip_blocklist', function (Blueprint $table) {
            $table->id();
            $table->string('ip', 45)->unique();
            $table->string('reason')->nullable();
            $table->timestamp('blocked_until');
            $table->integer('attempts')->default(1);
            $table->timestamps();
        });
    }
});

afterEach(function () {
    config(['geolocation.login_security.model' => LoginAttempt::class]);
    Schema::dropIfExists('custom_geolocation_login_attempts');
});

it('resolves and records through the configured login attempt model', function () {
    expect(LoginAttempt::resolveModel())->toBe(CustomLoginAttempt::class);

    $user = makeLoginUser();

    $attempt = app(LoginSecurityManager::class)
        ->recordSuccessfulLogin($user, 'web', requestWith('8.8.8.8'));

    expect($attempt)->toBeInstanceOf(CustomLoginAttempt::class)
        ->and(CustomLoginAttempt::query()->count())->toBe(1)
        ->and(Schema::hasTable('geolocation_login_attempts'))->toBeFalse();
});

it('runs history checks against the configured model', function () {
    $user = makeLoginUser();

    $old = new CustomLoginAttempt([
        'successful' => true,
        'blocked' => false,
        'device_fingerprint' => 'known-device',
    ]);
    $old->created_at = now()->subDay();
    $old->authenticatable()->associate($user);
    $old->save();

    $current = new CustomLoginAttempt([
        'successful' => true,
        'blocked' => false,
        'device_fingerprint' => 'new-device',
    ]);
    $current->created_at = now();
    $current->authenticatable()->associate($user);
    $current->save();

    $history = app(AttemptHistory::class);

    expect($history->hasDevice($current))->toBeFalse()
        ->and($history->successfulCount($current))->toBe(1)
        ->and(app(NewDeviceCheck::class)->check($current))->not->toBeNull();
});

it('prunes attempts from the configured model table', function () {
    $user = makeLoginUser();

    $old = new CustomLoginAttempt(['successful' => true]);
    $old->created_at = now()->subDays(400);
    $old->authenticatable()->associate($user);
    $old->save();

    $recent = new CustomLoginAttempt(['successful' => true]);
    $recent->created_at = now()->subDay();
    $recent->authenticatable()->associate($user);
    $recent->save();

    config(['geolocation.login_security.prune_after_days' => 365]);

    $this->artisan('geolocation:prune')
        ->expectsConfirmation('Delete the records listed above?', 'yes')
        ->assertSuccessful();

    expect(CustomLoginAttempt::find($old->id))->toBeNull()
        ->and(CustomLoginAttempt::find($recent->id))->not->toBeNull();
});

class CustomLoginAttempt extends LoginAttempt
{
    protected $table = 'custom_geolocation_login_attempts';
}

function createCustomLoginAttemptsTable(): void
{
    Schema::create('custom_geolocation_login_attempts', function (Blueprint $table) {
        $table->id();
        $table->nullableMorphs('authenticatable', 'custom_attempts_authenticatable');
        $table->string('guard')->nullable();
        $table->boolean('successful')->default(false);
        $table->boolean('blocked')->default(false);
        $table->string('identifier_hash', 64)->nullable();
        $table->string('ip', 45)->nullable();
        $table->string('ip_hash', 64)->nullable();
        $table->char('country_code', 2)->nullable();
        $table->char('continent_code', 2)->nullable();
        $table->string('city')->nullable();
        $table->string('region')->nullable();
        $table->decimal('latitude', 10, 7)->nullable();
        $table->decimal('longitude', 10, 7)->nullable();
        $table->string('device_fingerprint', 64)->nullable();
        $table->text('user_agent')->nullable();
        $table->unsignedSmallInteger('risk_score')->nullable();
        $table->string('risk_level', 16)->nullable();
        $table->json('reasons')->nullable();
        $table->json('properties')->nullable();
        $table->timestamps();
    });
}
