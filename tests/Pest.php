<?php

use Bkhim\Geolocation\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

uses(TestCase::class)->in('.');

afterEach(function () {
    // SQLite in-memory tests get a fresh database per test. The MySQL/Postgres
    // CI matrix shares one database, so clean up package tables explicitly to
    // preserve the same isolation.
    foreach ([
        'geolocation_login_attempts',
        'custom_geolocation_login_attempts',
        'user_login_locations',
        'geolocation_ip_blocklist',
        'login_security_test_users',
        'auth_attempt_users',
        'test_users',
    ] as $table) {
        Illuminate\Support\Facades\Schema::dropIfExists($table);
    }
});

if (! function_exists('createLoginAttemptsTable')) {
    /**
     * Mirrors database/migrations/..._create_geolocation_login_attempts_table.php
     */
    function createLoginAttemptsTable(): void
    {
        if (Schema::hasTable('geolocation_login_attempts')) {
            return;
        }

        Schema::create('geolocation_login_attempts', function (Blueprint $table) {
            $table->id();
            $table->nullableMorphs('authenticatable', 'geo_attempts_authenticatable');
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
}

if (! function_exists('dropLoginAttemptsTable')) {
    function dropLoginAttemptsTable(): void
    {
        Schema::dropIfExists('geolocation_login_attempts');
    }
}

if (! class_exists('LoginSecurityTestUser')) {
    class LoginSecurityTestUser extends \Illuminate\Database\Eloquent\Model
    {
        protected $table = 'login_security_test_users';

        protected $fillable = ['name', 'email'];
    }
}

if (! function_exists('makeLoginUser')) {
    function makeLoginUser(): LoginSecurityTestUser
    {
        if (! Schema::hasTable('login_security_test_users')) {
            Schema::create('login_security_test_users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email');
                $table->timestamps();
            });
        }

        return LoginSecurityTestUser::create([
            'name' => 'Test',
            'email' => 'test'.uniqid().'@example.com',
        ]);
    }
}

if (! function_exists('requestWith')) {
    function requestWith(string $ip, ?string $userAgent = 'Mozilla/5.0 Test'): \Illuminate\Http\Request
    {
        return \Illuminate\Http\Request::create(
            '/login',
            'POST',
            [],
            [],
            [],
            array_filter(['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $userAgent])
        );
    }
}

if (! function_exists('makeAttempt')) {
    function makeAttempt(?LoginSecurityTestUser $user, array $attributes = []): \Bkhim\Geolocation\Models\LoginAttempt
    {
        $attempt = new \Bkhim\Geolocation\Models\LoginAttempt;

        $defaults = [
            'successful' => true,
            'blocked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if ($user) {
            $defaults['authenticatable_type'] = get_class($user);
            $defaults['authenticatable_id'] = $user->getKey();
        }

        $attempt->forceFill(array_merge($defaults, $attributes));
        $attempt->save();

        return $attempt;
    }
}

if (! class_exists('AlwaysFlagCheck')) {
    class AlwaysFlagCheck implements \Bkhim\Geolocation\Contracts\SecurityCheck
    {
        public function check(\Bkhim\Geolocation\Models\LoginAttempt $attempt, array $options = []): ?\Bkhim\Geolocation\Security\CheckResult
        {
            return \Bkhim\Geolocation\Security\CheckResult::make('Always flags');
        }
    }
}

if (! class_exists('AlwaysFlagTwoCheck')) {
    class AlwaysFlagTwoCheck implements \Bkhim\Geolocation\Contracts\SecurityCheck
    {
        public function check(\Bkhim\Geolocation\Models\LoginAttempt $attempt, array $options = []): ?\Bkhim\Geolocation\Security\CheckResult
        {
            return \Bkhim\Geolocation\Security\CheckResult::make('Always flags too');
        }
    }
}

if (! class_exists('RecordingAction')) {
    class RecordingAction implements \Bkhim\Geolocation\Contracts\SecurityAction
    {
        public static array $handled = [];

        public function handle(\Bkhim\Geolocation\Models\LoginAttempt $attempt): void
        {
            static::$handled[] = $attempt->getKey();
        }
    }
}
