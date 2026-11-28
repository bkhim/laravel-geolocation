# Testing

This package includes comprehensive tests using Pest PHP.

## Running Tests

The suite currently contains **253 tests / 570 assertions**.

```bash
# Run all tests
composer test          # = vendor/bin/pest

# Run a specific file
vendor/bin/pest tests/Unit/Providers/IpApiTest.php

# Run with coverage (requires xdebug/pcov)
vendor/bin/pest --coverage
```

## Database matrix

The migration and full suite are exercised against SQLite, MySQL 8, and
PostgreSQL 16. CI starts both database services and runs the suite with
`DB_CONNECTION=mysql` and `DB_CONNECTION=pgsql`.

```bash
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=geolocation_test \
DB_USERNAME=geo DB_PASSWORD=geo vendor/bin/pest --ci

DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_DATABASE=geolocation_test \
DB_USERNAME=geo DB_PASSWORD=geo vendor/bin/pest --ci
```

Tests clean up the package tables after each test, so the shared CI database
stays isolated. `Http::preventStrayRequests()` is enabled globally; a test that
forgets to fake an HTTP call fails instead of reaching a provider.

## Test Structure

```
tests/
├── Feature/
│   └── GeolocationServiceProviderTest.php
├── Unit/
│   ├── Addons/
│   │   ├── AnonymizationTest.php
│   │   ├── GdprTest.php
│   │   └── Middleware/
│   │       ├── GeoMiddlewareTest.php
│   │       └── GeoRateLimitMiddlewareTest.php
│   ├── Security/       # login attempts, checks, actions, fingerprints, reputation
│   ├── Database/LoginAttemptsMigrationTest.php  # SQLite/MySQL/Postgres
│   ├── Listeners/      # auth-event recording
│   ├── Boost/SkillTest.php  # agent skill front matter + reference links
│   ├── Console/PruneOldDataCommandTest.php
│   ├── Config/
│   │   └── GeolocationConfigTest.php
│   ├── Console/GeolocationCommandTest.php
│   ├── Models/IpBlocklistTest.php
│   ├── Providers/ (6 provider suites)
│   ├── Services/
│   │   ├── AnomalyDetectorTest.php
│   │   ├── AuditLoggerTest.php
│   │   └── ThreatIntelligenceServiceTest.php
│   ├── Traits/
│   │   ├── CachesGeolocationDataTest.php
│   │   └── HasGeolocationTest.php
│   ├── GeolocationDetailsTest.php
│   └── GeolocationManagerTest.php
└── TestCase.php
```

## Writing Tests

```php
test('geolocation lookup returns correct data', function () {
    $details = Geolocation::lookup('8.8.8.8');
    
    expect($details->getCountryCode())->toBe('US');
    expect($details->getCity())->toBe('Mountain View');
});

test('can use specific driver', function () {
    $details = Geolocation::driver('maxmind')->lookup('8.8.8.8');
    
    expect($details)->toBeInstanceOf(GeolocationDetails::class);
});

test('handles invalid IP', function () {
    expect(fn () => Geolocation::lookup('invalid-ip'))
        ->toThrow(GeolocationException::class);
});
```

## Mocking Providers

```php
test('uses fallback when primary fails', function () {
    config(['geolocation.fallback.enabled' => true]);
    config(['geolocation.fallback.order' => ['ipinfo', 'maxmind']]);
    
    $details = Geolocation::lookup('8.8.8.8');
    
    expect($details->getCountryCode())->toBe('US');
});
```

## Testing Events

```php
test('dispatches HighRiskIpDetected event', function () {
    Event::fake();
    
    // Trigger detection
    $details = Geolocation::lookup('8.8.8.8');
    // ... trigger high-risk condition
    
    Event::assertDispatched(HighRiskIpDetected::class);
});
