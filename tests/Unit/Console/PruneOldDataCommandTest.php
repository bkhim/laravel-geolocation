<?php

use Bkhim\Geolocation\Models\IpBlocklist;
use Bkhim\Geolocation\Models\LoginHistory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::dropIfExists('user_login_locations');
    Schema::dropIfExists('geolocation_ip_blocklist');
    createLoginAttemptsTable();

    if (! Schema::hasTable('user_login_locations')) {
        Schema::create('user_login_locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('ip', 45)->nullable();
            $table->timestamp('occurred_at');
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
    dropLoginAttemptsTable();
    Schema::dropIfExists('user_login_locations');
    Schema::dropIfExists('geolocation_ip_blocklist');
});

it('prunes old login attempts as part of geolocation:prune', function () {
    $user = makeLoginUser();

    $old = makeAttempt($user, ['created_at' => now()->subDays(400)]);
    $new = makeAttempt($user, ['created_at' => now()->subDay()]);

    $this->artisan('geolocation:prune')
        ->expectsConfirmation('Delete the records listed above?', 'yes')
        ->assertSuccessful();

    expect(\Bkhim\Geolocation\Models\LoginAttempt::find($old->id))->toBeNull()
        ->and(\Bkhim\Geolocation\Models\LoginAttempt::find($new->id))->not->toBeNull();
});

it('keeps attempts when --keep-attempts is passed', function () {
    $user = makeLoginUser();
    $old = makeAttempt($user, ['created_at' => now()->subDays(400)]);

    // Nothing is eligible, so the command exits before asking for confirmation.
    $this->artisan('geolocation:prune --keep-attempts')->assertSuccessful();

    expect(\Bkhim\Geolocation\Models\LoginAttempt::find($old->id))->not->toBeNull();
});
