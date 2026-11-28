---
name: detecting-suspicious-logins
description: "Installs and customizes suspicious-login detection in bkhim/laravel-geolocation. Use when working with login risk scoring, presets, checks, actions, blocking, notifications, login attempts and history, device fingerprints, or geolocation and IP reputation drivers in this package."
---

# Detecting suspicious logins

This is the login-security half of `bkhim/laravel-geolocation`. It records
authentication attempts, scores successful logins, stores reasons, and runs
actions for a risk level. It does not provide a login UI, MFA challenge, session
management UI, or API-token revocation.

Use the `Bkhim\Geolocation` namespace and the
`Bkhim\Geolocation\Facades\LoginSecurity` facade (alias `LoginSecurity`).

## Choose the integration

1. Inspect `config/geolocation.php` (`login_security`), the selected preset, the
   app's auth flow, and any existing package customisations before changing
   behavior.
2. For standard Laravel authentication (Breeze, Jetstream, Fortify, or a custom
   session login that fires `Illuminate\Auth\Events\Login` and `Failed`), use
   automatic recording. Do not also call the facade for the same login.
3. For custom authentication or API tokens, record manually before issuing a
   token. `BlockLoginAction` only works with session guards.
4. For a dry score, use `assess()`. It fills score, level, and reasons without
   saving, dispatching events, or running actions.

## Install and upgrade

```bash
composer require bkhim/laravel-geolocation
php artisan geolocation:install
```

The command publishes `config/geolocation.php` and the migrations and offers to
migrate.

### Upgrading an app that already uses the package

> v4.8 is **enabled by default, but the default actions only write an audit
> log**. After upgrading and migrating, logins are recorded and scored; nothing
> emails users or blocks logins unless you add `NotifyUserAction` /
> `BlockLoginAction`. This keeps upgrades free of user-visible surprises.

For v4.7 -> v4.8:

```bash
composer update bkhim/laravel-geolocation
php artisan vendor:publish --tag=geolocation-migrations
php artisan migrate
php artisan config:clear   # and config:cache in production
```

The new table is `geolocation_login_attempts`; the migration is additive and
reversible. Existing tables, traits, events, and config keys are unchanged.

Deploy with one of these first if you want a controlled rollout:

```env
GEOLOCATION_LOGIN_SECURITY_ENABLED=false
```

```php
'preset' => \Bkhim\Geolocation\Presets\MonitorOnlyPreset::class,
```

`MonitorOnlyPreset` scores and stores attempts but runs no actions. Events still
fire. Use it to review scores before enabling notifications or blocking.
`NonePreset` records only, but it also skips fingerprints and locations, so
switching to checks later can make known devices look new.

If code deploys before the migration, logins continue to work: the manager
detects the missing table, skips writes, and logs one warning. Restart long-lived
workers (Octane/RoadRunner/Swoole) after deploy.

See [upgrading an existing install](references/upgrading.md) for republishing
rules, rollback, coexistence with `recordLoginLocation()`, and a post-upgrade
checklist.

If you add `NotifyUserAction`, it sends synchronously with
`Mail::to($email)->send(...)`. It needs an email on the authenticatable,
configured mail, and a queue worker only if you make the mailable queueable. It
does not require `Notifiable`. Disable just the email with
`login_security.notify.enabled=false`.

## Configure

All login-security behavior lives in `config/geolocation.php` under
`login_security`:

```php
'login_security' => [
    'enabled' => env('GEOLOCATION_LOGIN_SECURITY_ENABLED', true),
    'auto_record' => env('GEOLOCATION_LOGIN_SECURITY_AUTO_RECORD', true),
    'skip_remembered' => env('GEOLOCATION_LOGIN_SECURITY_SKIP_REMEMBERED', true),

    'preset' => \Bkhim\Geolocation\Presets\DefaultPreset::class,
    'thresholds' => ['medium' => 40, 'high' => 70],

    'checks' => [/* check class => points, or false to disable */],
    'check_options' => [/* check class => options */],
    'custom_checks' => [/* extra check classes */],

    'actions' => [
        // Upgrade-safe default: audit log only.
        'medium' => [\Bkhim\Geolocation\Actions\LogAction::class],
        'high' => [\Bkhim\Geolocation\Actions\LogAction::class],
    ],

    'notify' => [
        'enabled' => env('GEOLOCATION_LOGIN_SECURITY_NOTIFY', true),
    ],
    'block' => [
        'error_key' => env('GEOLOCATION_LOGIN_SECURITY_BLOCK_FIELD', 'email'),
        'message' => env('GEOLOCATION_LOGIN_SECURITY_BLOCK_MESSAGE', 'This sign-in was blocked for security reasons.'),
    ],

    'device_fingerprinter' => \Bkhim\Geolocation\Fingerprinters\UserAgentFingerprinter::class,
    'mailable' => \Bkhim\Geolocation\Mail\SuspiciousLoginMail::class,
    'model' => \Bkhim\Geolocation\Models\LoginAttempt::class,
    'prune_after_days' => 365,
    'dedupe_seconds' => 2,
],
```

`enabled=false` disables the automatic listeners; explicit facade calls still
record. `auto_record=false` also stops automatic recording. Both are checked by
the listener at request time. `dedupe_seconds` suppresses a duplicate successful
record for the same user and guard inside that window; blocked attempts are
never treated as duplicates. Set it to `0` to record every event.

## Presets and risk levels

A preset decides which checks run, the thresholds, and the actions per level.
Built-ins:

- `DefaultPreset`: config-driven checks, thresholds, and actions.
- `MonitorOnlyPreset`: same checks and scores, no actions.
- `NonePreset`: records the attempt with no location lookup, checks, score, or
  actions. Score, level, and reasons stay `null`; only
  `LoginAttemptRecorded` fires. Because it also skips the fingerprint, switching
  to a scoring preset later can make existing devices look new; use
  `MonitorOnlyPreset` first if you plan to enable checks.

Default thresholds are medium 40 and high 70. Score is the sum of flagged check
weights, capped at 100. Low risk runs no actions. Medium risk runs only the
medium actions. High risk runs only the high actions, not medium plus high.

The default actions only write an audit log. They never email or block a login.
Add `NotifyUserAction` when you want emails, and `BlockLoginAction` last for high
risk when blocking is desired:

```php
'actions' => [
    'medium' => [
        \Bkhim\Geolocation\Actions\LogAction::class,
        \Bkhim\Geolocation\Actions\NotifyUserAction::class,
    ],
    'high' => [
        \Bkhim\Geolocation\Actions\LogAction::class,
        \Bkhim\Geolocation\Actions\NotifyUserAction::class,
        \Bkhim\Geolocation\Actions\BlockLoginAction::class,
    ],
],
```

Choose a preset per login in a service provider's `boot()` method:

```php
use Bkhim\Geolocation\Facades\LoginSecurity;
use Bkhim\Geolocation\Presets\NonePreset;

LoginSecurity::determinePresetUsing(function ($attempt) {
    if ($attempt->properties['skip_checks'] ?? false) {
        return NonePreset::class; // class-string or an instance
    }

    return config('geolocation.login_security.preset');
});
```

Resolve per-login state inside the callback rather than capturing a request at
registration time. Never return `null`; return `NonePreset` to skip assessment.

A custom preset can extend `DefaultPreset` and override what it needs:

```php
namespace App\Security;

use Bkhim\Geolocation\Actions\BlockLoginAction;
use Bkhim\Geolocation\Actions\NotifyUserAction;
use Bkhim\Geolocation\Checks\NewDeviceCheck;
use Bkhim\Geolocation\Checks\NewCountryCheck;
use Bkhim\Geolocation\Presets\DefaultPreset;

class StrictPreset extends DefaultPreset
{
    public function checks(): array
    {
        return [
            NewDeviceCheck::class => 30,
            NewCountryCheck::class => 40,
        ];
    }

    public function onMediumRisk(): array
    {
        return [NotifyUserAction::class];
    }

    public function onHighRisk(): array
    {
        return [NotifyUserAction::class, BlockLoginAction::class];
    }
}
```

Register it with `'preset' => App\Security\StrictPreset::class`. The full
`SecurityPreset` contract also has `thresholds()` and `forAttempt()`; extending
`DefaultPreset` inherits sensible implementations.

## Checks

The default checks are listed below. Scores are points, not probabilities.
Read [checks and presets](references/checks-and-presets.md) before changing
options or writing a custom check.

| Check | Flags | Default |
|---|---|---|
| `NewDeviceCheck` | Fingerprint absent from trusted history | 25 |
| `NewIpCheck` | IP absent from trusted history | 10 |
| `NewCountryCheck` | Country absent from trusted history | 30 |
| `MultipleCountriesCheck` | Another country within the window | 40 |
| `ImpossibleTravelCheck` | Speed above `max_speed` km/h | 60 |
| `CountryCheck` | Blocked, or outside the allow list | 50 |
| `FailedAttemptsCheck` | Enough failed logins for the account | 30 |
| `CredentialStuffingCheck` | Enough accounts failed from one IP | 40 |
| `UnusualTimeCheck` | Hour outside the learned window | 15 |
| `SuspiciousUserAgentCheck` | Missing/scripted/headless UA | 20 |
| `IpReputationCheck` | Tor exit node or bad reputation | 50 |

Options are configured per class in `check_options`:

```php
'check_options' => [
    \Bkhim\Geolocation\Checks\CountryCheck::class => [
        'allow' => ['BE', 'NL'],
        'block' => ['KP'],
    ],
    \Bkhim\Geolocation\Checks\ImpossibleTravelCheck::class => ['max_speed' => 900],
    \Bkhim\Geolocation\Checks\FailedAttemptsCheck::class => [
        'max_failures' => 5,
        'window_minutes' => 15,
    ],
],
```

Disable a check with `false`:

```php
\Bkhim\Geolocation\Checks\NewIpCheck::class => false,
```

The first successful login is never flagged as a new device, IP, or country.
Failed and blocked attempts are not trusted history. Missing location data
makes location checks pass rather than flag.

## Actions and events

Actions run in order for the computed level. Built-ins:

- `NotifyUserAction`: emails `$attempt->authenticatable->email` with the
  configured mailable, unless notifications are disabled or the user has no
  email. Failures are reported, not thrown.
- `LogAction`: writes to the audit logger.
- `BlockLoginAction`: marks the attempt blocked, dispatches `LoginBlocked`, logs
  the guard out, invalidates the session, and throws a `ValidationException` so
  the login request is rejected (`block.error_key` / `block.message`). Put it
  last. It cannot revoke API tokens.

A custom action implements `Contracts\SecurityAction::handle(LoginAttempt)` and
is returned from a preset or listed under `actions`. Keep slow work (mail,
webhooks) queued; actions run in the login request.

Events, each with a public `$loginAttempt` property:

- `LoginAttemptRecorded`: after the attempt is saved and, for successful
  logins, scored.
- `SuspiciousLoginDetected`: medium/high successful login, before actions.
  Fires with `MonitorOnlyPreset`, never with `NonePreset`.
- `LoginBlocked`: when `BlockLoginAction` marks the attempt blocked.

Prefer events for app integrations instead of editing package logging. See
[actions and events](references/actions-and-events.md) for mailable
customisation and block-response patterns.

## Manual recording and assessment

```php
use Bkhim\Geolocation\Facades\LoginSecurity;

$attempt = LoginSecurity::recordSuccessfulLogin(
    $user,
    guard: 'api',
    request: $request,
    properties: ['token_name' => 'mobile'],
);

LoginSecurity::recordFailedLogin(
    user: null,
    identifier: $request->input('email'),
    guard: 'api',
    request: $request,
);

$model = config('geolocation.login_security.model');
$candidate = new $model([
    'successful' => true,
    'ip' => $request->ip(),
    'user_agent' => $request->userAgent(),
]);
$candidate->created_at = now();
$candidate->authenticatable()->associate($user);

LoginSecurity::assess($candidate, preset: null); // no save, events, or actions
```

`recordSuccessfulLogin()` looks up location, scores, saves, dispatches events,
and runs actions. It returns `null` if the attempt table is missing.
`assess()` uses the preset resolver unless you pass a preset, mutates and
returns the attempt, and does not save or act; checks may still perform cached
reputation lookups. Never store passwords or tokens in `properties`.

Do not use both automatic and manual recording for one login. For API tokens,
record after validating credentials but before issuing the token, and use a
preset whose actions fit a stateless guard.

## History, retention, and extension

`LoginAttempt` is a polymorphic model: history belongs to the authenticatable
across guards. Useful API:

- `successful()` and `suspicious()` query scopes.
- `isSuccessful()`, `isSuspicious()`, `isHighRisk()`, `isBlocked()`.
- `reasonMessages()` returns the stored human-readable reasons.
- `ipAddress()` returns the exact in-memory IP when available, otherwise the
  stored (possibly masked) IP.
- `authenticatable()` is the morph relation.

Prune with `php artisan geolocation:prune` or `model:prune`:

```php
Schedule::command('model:prune', [
    '--model' => [\Bkhim\Geolocation\Models\LoginAttempt::class],
])->daily();
```

`prune_after_days` defaults to 365. Aggressive pruning removes the history the
checks rely on, so a known device or country can look new again.

Extension points:

- `Contracts\SecurityCheck` for a signal.
- `Contracts\SecurityAction` for a response.
- `Contracts\SecurityPreset` for a policy.
- `Contracts\DeviceFingerprinter` for device identity.
- `Contracts\IpReputationDriver` for reputation.
- `login_security.model` for a `LoginAttempt` subclass (set its own `$table`,
  connection, relations, or scopes).

Read [drivers and fingerprints](references/drivers-and-fingerprints.md) and
[recording and history](references/recording-and-history.md) for details,
privacy behavior, and test recipes.

Full documentation: the package's `docs/security/login-security.md` and
`docs/upgrading.md`. Upgrade details for existing apps are also in
[upgrading an existing install](references/upgrading.md).
