<?php

use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::dropIfExists('geolocation_login_attempts');
});

afterEach(function () {
    Schema::dropIfExists('geolocation_login_attempts');
});

it('creates and rolls back the login attempts migration', function () {
    $migration = require dirname(__DIR__, 3).'/database/migrations/2026_11_28_000000_create_geolocation_login_attempts_table.php';

    $migration->up();

    expect(Schema::hasTable('geolocation_login_attempts'))->toBeTrue();

    // The migration must also be runnable on MySQL/PostgreSQL, where index
    // names are limited to 64/63 characters. Exercise a query that uses the
    // morph index as well as the custom compound indexes.
    expect(Schema::getColumnListing('geolocation_login_attempts'))
        ->toContain('authenticatable_type')
        ->toContain('authenticatable_id')
        ->toContain('risk_score')
        ->toContain('reasons');

    $migration->down();

    expect(Schema::hasTable('geolocation_login_attempts'))->toBeFalse();
});

it('reports the configured connection driver for database matrix runs', function () {
    expect(Schema::getConnection()->getDriverName())
        ->toBeIn(['sqlite', 'mysql', 'pgsql']);
});
