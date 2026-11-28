---
name: laravel-geolocation
description: "Uses and customizes bkhim/laravel-geolocation for IP geolocation, providers, caching, timezone and currency, login-history traits, geo-blocking middleware, risk scoring, GDPR anonymization, and suspicious-login detection. Use when installing, configuring, debugging, testing, or extending this package."
---

# Laravel Geolocation

This package is the geolocation and security toolkit behind `Bkhim\Geolocation`.
It handles IP lookups, provider selection, caching, personalization, user login
history, middleware, risk scoring, privacy, and an automatic login-risk
pipeline. It does not provide a login UI, MFA challenge screens, or token
issuance.

## Before changing anything

1. Read `config/geolocation.php`, the selected default provider, and the app's
   existing auth flow.
2. Check whether the app already uses `recordLoginLocation()` (the
   `user_login_locations` history) or the newer `LoginSecurity` pipeline
   (`geolocation_login_attempts`). They are independent; do not duplicate the
   same login into both pipelines for the same decision.
3. Prefer config, published migrations, and the package contracts over editing
   `vendor/`. Keep provider keys and API tokens in environment-backed config.
4. Load the `detecting-suspicious-logins` skill for login scoring, checks,
   presets, actions, fingerprints, or reputation drivers.

## Install and upgrade

```bash
composer require bkhim/laravel-geolocation
php artisan geolocation:install
```

`geolocation:install` publishes the config and migrations and offers to migrate.
It is safe on a fresh app. To publish separately:

```bash
php artisan vendor:publish --tag=geolocation-config
php artisan vendor:publish --tag=geolocation-migrations
php artisan migrate
```

The package supports Laravel 12–13 and PHP 8.2+. The service provider and
facades are auto-discovered. For an existing install upgrading to v4.8, read
[operations and upgrades](references/operations-and-upgrades.md) before
migrating. Login security is enabled by default after the additive migration,
so plan a controlled rollout (`MonitorOnlyPreset` or
`GEOLOCATION_LOGIN_SECURITY_ENABLED=false`) if surprise emails or new scoring
would be a problem.

## First lookup

```php
use Bkhim\Geolocation\Geolocation;

$details = Geolocation::lookup();          // current request IP
$details = Geolocation::lookup('8.8.8.8'); // explicit IP

$details->getCity();
$details->getCountryCode();
$details->getTimezone();
$details->getCurrencyCode();
$details->isProxy();
$details->isTor();

Geolocation::driver('maxmind')->lookup('8.8.8.8');
Geolocation::clearCache('8.8.8.8', 'ipapi');
Geolocation::getCacheKey('8.8.8.8');
```

`GeolocationDetails` also exposes region, coordinates, continent, ISP/ASN,
connection type, postal code, flags, maps links, and validation helpers. Read
[geolocation core](references/geolocation-core.md) for the full surface and
provider behavior.

## Configuration and providers

The default provider is `geolocation.drivers.default` (`ipapi` unless changed).
Providers live under `geolocation.providers.*`; each has a `driver` and
provider-specific options. Built-in drivers:

`ipapi`, `ip2location`, `ipinfo`, `maxmind`, `ipstack`, `ipgeolocation`,
`cloudflare`, and `null`.

- `cloudflare` reads visitor location headers from the current request. It
  requires Cloudflare, a managed transform for city/coordinates, and correctly
  configured trusted proxies. Never trust forwarded headers from an untrusted
  origin.
- `null` returns only the IP and never performs an external lookup. Use it when
  privacy requires no third-party calls.
- `maxmind` reads a local database; no network request per lookup.
- Provider keys belong in `.env`, e.g. `GEOLOCATION_IPINFO_ACCESS_TOKEN`.

Caching is configurable with `geolocation.cache` (store, prefix, TTL, tags, and
sliding expiration). Cached values are keyed by provider and IP. Do not assume
a lookup is fresh; call `Geolocation::clearCache()` when a stale result matters.

## Traits, middleware, and risk scoring

Register the traits on the user model:

```php
use Bkhim\Geolocation\Traits\HasGeolocationSecurity;

class User extends Authenticatable
{
    use HasGeolocationSecurity;
}
```

`HasGeolocationSecurity` includes `HasGeolocation` and adds
`getRiskScore()`, `isHighRiskLogin()`, and `requiresMfaDueToLocation()`.
Call `$user->recordLoginLocation($request->ip())` to append history, or use the
automatic login-security pipeline instead. The older trait path stores history
in `user_login_locations`; it does not score the new `LoginAttempt` model.

Route middleware aliases are registered automatically:

```php
Route::get('/us-only', fn () => 'ok')->middleware('geo.allow:US,CA');
Route::get('/admin')->middleware('geo.deny:CN,RU,KP');
Route::post('/api/data')->middleware('geo.ratelimit');
Route::post('/login')->middleware('geo.security');
```

`geo.ratelimit` requires `addons.rate_limiting.enabled`; `geo.security` blocks
blocklisted IPs and audits threat-flagged IPs (optionally auto-blocking them). See
[traits, middleware, and privacy](references/traits-middleware-privacy.md) for
configuration and failure behavior.

## Suspicious-login detection

Recording and scoring can be fully automatic:

```php
// config/geolocation.php
'login_security' => [
    'enabled' => env('GEOLOCATION_LOGIN_SECURITY_ENABLED', true),
    'auto_record' => env('GEOLOCATION_LOGIN_SECURITY_AUTO_RECORD', true),
    'thresholds' => ['medium' => 40, 'high' => 70],
],
```

The package listens to `Illuminate\Auth\Events\Login` and `Failed`, stores a
`LoginAttempt`, scores it with the configured checks, and runs the matching
actions. The default actions only write an audit log; notifications and blocking
are opt-in. Read the
`detecting-suspicious-logins` skill before adding checks, changing thresholds,
blocking logins, or integrating an API-token flow.

For custom authentication, use the facade:

```php
use Bkhim\Geolocation\Facades\LoginSecurity;

$attempt = LoginSecurity::recordSuccessfulLogin($user, 'api', $request);
$preview = LoginSecurity::assess($candidateAttempt);
```

Do not combine automatic recording with a manual call for the same login.

## Operations

- `php artisan geolocation:audit` checks configuration and provider readiness.
- `php artisan geolocation:cache info|clear` inspects and clears lookup caches.
- `php artisan geolocation:prune` removes old login history, old login attempts,
  and expired blocks. Add `--dry-run`, `--days=`, `--keep-blocks`, or
  `--keep-attempts` as needed.
- `php artisan geolocation:update-maxmind` refreshes the MaxMind database.
- `model:prune` also works for `LoginAttempt` through `MassPrunable`.

Schedule pruning explicitly; the package does not schedule it for you. Keep
enough history for device/country checks to remain meaningful.

## Testing and extension points

Use Laravel's fakes (`Http::fake()`, `Mail::fake()`, `Event::fake()`, cache and
time helpers) instead of live provider calls. Put the test IP in the request
(`REMOTE_ADDR`) and set the login-security geolocation driver to `null` unless
the test is specifically about locating. Never assert against real API keys.

Extend through:

- `Contracts\LookupInterface` + a provider entry for a new geolocation provider.
- `Contracts\SecurityCheck` for a new signal.
- `Contracts\SecurityAction` for a new response.
- `Contracts\SecurityPreset` for a new policy.
- `Contracts\DeviceFingerprinter` for a different device identity.
- `Contracts\IpReputationDriver` for another reputation source.

Full documentation lives in the package's `docs/` directory.
