# Suspicious Login Detection

Score logins using device, location and account history, then log, notify the
user, block the login or run your own actions — with no code in your login
controller. The default only writes an audit log; notifications and blocking are
opt-in, so an upgrade cannot email or lock out users by surprise.

## How it works

Once installed and migrated, the package listens for Laravel's
`Illuminate\Auth\Events\Login` and `Failed` events (Breeze, Jetstream, Fortify
and custom session logins all fire them), records a `LoginAttempt`, runs the
configured checks, maps the score to a risk level and runs the actions.

```
score 0-39  -> low     : recorded, nothing else
score 40-69 -> medium  : medium actions (default: audit log)
score 70-100-> high    : high actions (default: audit log; add NotifyUserAction / BlockLoginAction)
```

The first login of a user is never flagged as a new device/IP/country. Failed
and blocked logins never make a device/IP/country "known". Remember-me
re-authentication is skipped by default.

## Configuration

```php
'login_security' => [
    'enabled' => env('GEOLOCATION_LOGIN_SECURITY_ENABLED', true),
    'auto_record' => env('GEOLOCATION_LOGIN_SECURITY_AUTO_RECORD', true),
    'skip_remembered' => env('GEOLOCATION_LOGIN_SECURITY_SKIP_REMEMBERED', true),

    'preset' => \Bkhim\Geolocation\Presets\DefaultPreset::class,
    'thresholds' => ['medium' => 40, 'high' => 70],

    'checks' => [
        \Bkhim\Geolocation\Checks\NewDeviceCheck::class => 25,
        \Bkhim\Geolocation\Checks\NewIpCheck::class => 10,
        \Bkhim\Geolocation\Checks\NewCountryCheck::class => 30,
        \Bkhim\Geolocation\Checks\MultipleCountriesCheck::class => 40,
        \Bkhim\Geolocation\Checks\ImpossibleTravelCheck::class => 60,
        \Bkhim\Geolocation\Checks\CountryCheck::class => 50,
        \Bkhim\Geolocation\Checks\FailedAttemptsCheck::class => 30,
        \Bkhim\Geolocation\Checks\CredentialStuffingCheck::class => 40,
        \Bkhim\Geolocation\Checks\UnusualTimeCheck::class => 15,
        \Bkhim\Geolocation\Checks\SuspiciousUserAgentCheck::class => 20,
        \Bkhim\Geolocation\Checks\IpReputationCheck::class => 50,
    ],

    'check_options' => [
        // CountryCheck::class => ['allow' => ['BE', 'NL'], 'block' => ['KP']],
        // ImpossibleTravelCheck::class => ['max_speed' => 1000],
        // FailedAttemptsCheck::class => ['max_failures' => 5, 'window_minutes' => 15],
    ],

    'actions' => [
        // Upgrade-safe default: audit log only.
        'medium' => [\Bkhim\Geolocation\Actions\LogAction::class],
        'high' => [\Bkhim\Geolocation\Actions\LogAction::class],

        // Opt in to email/blocking when ready:
        // 'medium' => [LogAction::class, NotifyUserAction::class],
        // 'high' => [LogAction::class, NotifyUserAction::class, BlockLoginAction::class],
    ],

    'notify' => [
        'enabled' => env('GEOLOCATION_LOGIN_SECURITY_NOTIFY', true),
    ],

    // Used only when BlockLoginAction is in the action list.
    'block' => [
        'error_key' => env('GEOLOCATION_LOGIN_SECURITY_BLOCK_FIELD', 'email'),
        'message' => env(
            'GEOLOCATION_LOGIN_SECURITY_BLOCK_MESSAGE',
            'This sign-in was blocked for security reasons.'
        ),
    ],

    'device_fingerprinter' => \Bkhim\Geolocation\Fingerprinters\UserAgentFingerprinter::class,

    // Skip a duplicate successful record for the same user/guard within this
    // window (double submits, repeat Login events). 0 disables.
    'dedupe_seconds' => 2,
],
```

Disable a check with `false`:

```php
NewDeviceCheck::class => false,
```

### Checks

| Check | Flags when | Default score |
|---|---|---|
| `NewDeviceCheck` | device fingerprint never seen for this user | 25 |
| `NewIpCheck` | IP never seen for this user | 10 |
| `NewCountryCheck` | country never seen for this user | 30 |
| `MultipleCountriesCheck` | another country within 60 minutes | 40 |
| `ImpossibleTravelCheck` | faster than `max_speed` (km/h) since last login | 60 |
| `CountryCheck` | blocked country, or outside the allow list | 50 |
| `FailedAttemptsCheck` | N failed logins in a window | 30 |
| `CredentialStuffingCheck` | one IP failed for N accounts | 40 |
| `UnusualTimeCheck` | hour never seen after enough history | 15 |
| `SuspiciousUserAgentCheck` | empty or scripted/headless UA | 20 |
| `IpReputationCheck` | Tor exit node or AbuseIPDB threat | 50 |

Create your own by implementing
`Bkhim\Geolocation\Contracts\SecurityCheck` and returning a `CheckResult`, then
add it to `checks` or `custom_checks`.

### Presets

- `DefaultPreset` — configured checks and actions.
- `MonitorOnlyPreset` — runs checks and stores results, never acts.
- `NonePreset` — only records the attempt (no lookup, score or actions).

Choose per login:

```php
use Bkhim\Geolocation\Facades\LoginSecurity;
use Bkhim\Geolocation\Presets\NonePreset;

LoginSecurity::determinePresetUsing(function ($attempt) {
    return $attempt->authenticatable?->is_admin
        ? \App\Security\AdminPreset::class
        : NonePreset::class;
});
```

### Actions

- `LogAction` — audit log entry. **This is the default at medium and high risk.**
- `NotifyUserAction` — emails the account owner (mailable configurable). Opt-in.
- `BlockLoginAction` — marks the attempt blocked, logs the guard out and
  invalidates the session. Opt-in and **not** in the default action list; add it
  last for high risk when you want to block logins.
- Custom actions implement `Bkhim\Geolocation\Contracts\SecurityAction`.

The default actions only write an audit log. They never email or block a login,
so upgrading cannot surprise users. Add `NotifyUserAction::class` when you want
emails, and add `BlockLoginAction::class` last when you want to block.

`BlockLoginAction` throws a `ValidationException` so the login request is
rejected (a redirect with errors for web, 422 for APIs) instead of leaving the
current request authenticated. Put it last. It only makes sense for session
guards. For token APIs, record the attempt before issuing the token and refuse
to issue it when `$attempt->isSuspicious()`; custom action exceptions are caught
and reported, so do not rely on them to reject the request.

## Device fingerprints

- `UserAgentFingerprinter` (default): hashes the UA with version numbers removed.
- `CookieFingerprinter`: long-lived HTTP-only cookie, stores the SHA-256 hash.
  Requires the `web` middleware group and encrypted cookies.

## Geolocation and IP reputation drivers

```php
'geolocation' => [
    'driver' => env('GEOLOCATION_LOGIN_SECURITY_GEO_DRIVER', 'default'), // default|cloudflare|null|<provider>
    'cache_ttl' => 604800,
],
'ip_reputation' => [
    'driver' => env('GEOLOCATION_LOGIN_SECURITY_REPUTATION_DRIVER', 'null'), // null|tor|abuseipdb
    'cache_ttl' => 86400,
    'tor' => [
        'list_url' => env('GEOLOCATION_TOR_LIST_URL', 'https://check.torproject.org/torbulkexitlist'),
    ],
],
```

`null` never sends IPs to a third party. `cloudflare` reads `CF-IPCountry` and
visitor location headers with no external request. Private/reserved IPs are
never looked up.

## Manual recording (API tokens, custom flows)

```php
use Bkhim\Geolocation\Facades\LoginSecurity;

$attempt = LoginSecurity::recordSuccessfulLogin($user, 'api', $request);

if ($attempt?->isSuspicious()) {
    // Require MFA, refuse token, ...
}

LoginSecurity::recordFailedLogin($user, $request->email, 'api', $request);

// Score without saving or acting
$preview = LoginSecurity::assess(new LoginAttempt([...]));
$preview->risk_score;
```

Manual calls work even when `login_security.enabled=false` (that flag only
controls the automatic auth-event listeners), as long as the migration has run.

## Events

| Event | When |
|---|---|
| `LoginAttemptRecorded` | every attempt, after saving (scored for successful logins) |
| `SuspiciousLoginDetected` | a successful login scored medium/high, before actions |
| `LoginBlocked` | `BlockLoginAction` ran |

## Retention

```env
GEOLOCATION_LOGIN_SECURITY_PRUNE_DAYS=365
```

`php artisan geolocation:prune` removes old attempts (and expired blocks), or
schedule Laravel's `model:prune`:

```php
use Bkhim\Geolocation\Models\LoginAttempt;

Schedule::command('model:prune', ['--model' => [LoginAttempt::class]])->daily();
```

Aggressive pruning makes devices look new again — keep at least a few months.

## Privacy

- Stored IPs follow `user_trait.anonymization_mode` (`none`, `partial`, `full`);
  `full` stores neither the IP nor its hash, which disables IP-based checks.
- Failed-login identifiers are stored only as SHA-256 hashes.
- Use `GEOLOCATION_LOGIN_SECURITY_GEO_DRIVER=null` to avoid external lookups.

## Migrating from spatie/laravel-suspicious-login

The concepts map directly:

| Spatie | Here |
|---|---|
| `LoginAttempt` | `Bkhim\Geolocation\Models\LoginAttempt` |
| Presets (`DefaultPreset`, `MonitorOnlyPreset`, `NonePreset`) | same names under `Bkhim\Geolocation\Presets` |
| `NewDeviceCheck`, `ImpossibleTravelCheck`, ... | same names under `Bkhim\Geolocation\Checks` |
| `NotifyUserAction`, `BlockLoginAction` | same names under `Bkhim\Geolocation\Actions` |
| `SuspiciousLogin` facade | `Bkhim\Geolocation\Facades\LoginSecurity` |
| `login_attempts` table | `geolocation_login_attempts` |

Remove the Spatie package and its listeners after migrating data if needed.
Config lives under `login_security` instead of a separate file.

## Upgrading

See [Upgrading to v4.8](../upgrading.md) — the only required step is publishing
and running the new migration.
