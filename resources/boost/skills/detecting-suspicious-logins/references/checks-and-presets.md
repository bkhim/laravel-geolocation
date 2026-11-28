# Checks and presets

## Scoring model

Each check receives the current `LoginAttempt` and its options, then returns
either `null` (nothing suspicious) or a `CheckResult`. The preset maps each
check class to a weight (points added when it flags), or `false` to disable it.
The total is capped at 100.

```php
'checks' => [
    \Bkhim\Geolocation\Checks\NewDeviceCheck::class => 25,
    \Bkhim\Geolocation\Checks\NewIpCheck::class => false,
],
```

`custom_checks` is merged on top of the preset's checks. Both forms work:

```php
'custom_checks' => [
    \App\Security\DatacenterIpCheck::class => 35, // class => points
    \App\Security\AnotherCheck::class,            // list form gets 20 points
],
```

Options for a check come from `check_options[CheckClass]`; missing options use
the defaults below. A check can override its configured weight by returning
`CheckResult::make($reason, $score)`, but prefer weights in config.

Risk level:

```text
score < medium threshold        -> low
medium threshold <= score < high -> medium
score >= high threshold          -> high
```

Only successful logins are scored. Failed logins are stored for history checks.

## Built-in checks

### `NewDeviceCheck` (25)

Flags when the device fingerprint has never appeared in the user's prior
successful, unblocked attempts. Passes on the first successful login, when the
attempt has no fingerprint, or when the fingerprint is known. No options.

### `NewIpCheck` (10)

Flags when the attempt's `ip_hash` has never appeared in prior trusted history.
Passes on the first login, when no IP hash is stored (for example `full`
anonymization), or when the IP is known. No options.

### `NewCountryCheck` (30)

Flags when the attempt has a country that never appeared in prior trusted
history. Passes on the first login, when the current country is unknown, or when
the country is known. No options.

### `MultipleCountriesCheck` (40)

Flags when the user has another country in prior successful, unblocked history
within the window. Uses country codes, not coordinates. Unknown countries are
ignored.

```php
'check_options' => [
    \Bkhim\Geolocation\Checks\MultipleCountriesCheck::class => [
        'window_minutes' => 60,
    ],
],
```

### `ImpossibleTravelCheck` (60)

Compares coordinates with the most recent trusted attempt that has coordinates,
then flags when the implied speed exceeds `max_speed` in km/h. There is no
minimum-distance option; small jitter can still flag if it happens fast.

```php
'check_options' => [
    \Bkhim\Geolocation\Checks\ImpossibleTravelCheck::class => ['max_speed' => 1000],
],
```

Passes without coordinates or prior coordinate history. Elapsed time is floored
at one minute to avoid division by zero.

### `CountryCheck` (50)

Flags a blocked country, or a country outside a non-empty allow list. Blocked
takes precedence. Countries are uppercased; use ISO alpha-2 codes.

```php
'check_options' => [
    \Bkhim\Geolocation\Checks\CountryCheck::class => [
        'allow' => ['BE', 'NL', 'DE'],
        'block' => ['KP'],
    ],
],
```

Passes when the attempt has no country. Prefer `geo.deny` middleware for a hard
route block; this check only contributes risk unless you add a blocking action.

### `FailedAttemptsCheck` (30)

Flags a successful login when the account has at least `max_failures` failed
logins in `window_minutes`. It counts failures by `identifier_hash` when
present, otherwise by the user relation.

```php
'check_options' => [
    \Bkhim\Geolocation\Checks\FailedAttemptsCheck::class => [
        'max_failures' => 5,
        'window_minutes' => 15,
    ],
],
```

Unknown-account failures count toward that identifier, not toward a different
user's history.

### `CredentialStuffingCheck` (40)

Flags when one IP has failed logins for at least `max_accounts` distinct
identifiers in `window_minutes`. Requires an `ip_hash`; unknown accounts still
count because identifiers are hashed.

```php
'check_options' => [
    \Bkhim\Geolocation\Checks\CredentialStuffingCheck::class => [
        'max_accounts' => 5,
        'window_minutes' => 15,
    ],
],
```

### `UnusualTimeCheck` (15)

Learns the hours of prior successful logins, requires at least `min_history`,
and flags when the current hour is more than `tolerance_hours` away from every
known hour (including across midnight). Uses app-timezone timestamps.

```php
'check_options' => [
    \Bkhim\Geolocation\Checks\UnusualTimeCheck::class => [
        'min_history' => 5,
        'tolerance_hours' => 1,
    ],
],
```

### `SuspiciousUserAgentCheck` (20)

Flags an empty user agent or a known script/headless client: curl, wget, Python
requests/urllib, Go HTTP client, Java/OkHttp, libwww-perl, headless Chrome,
PhantomJS, Selenium, Puppeteer, Playwright, Scrapy, generic HTTP clients, and
Postman. No options.

### `IpReputationCheck` (50)

Flags when the configured reputation driver reports the IP as a threat. Uses
`ipAddress()` so the exact request IP is checked even when the stored IP is
masked. With the default `null` driver it always passes. No options; configure
`login_security.ip_reputation.driver`.

## Custom checks

Implement `Bkhim\Geolocation\Contracts\SecurityCheck`:

```php
namespace App\Security;

use Bkhim\Geolocation\Contracts\SecurityCheck;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Security\AttemptHistory;
use Bkhim\Geolocation\Security\CheckResult;

class DatacenterIpCheck implements SecurityCheck
{
    public function __construct(private AttemptHistory $history) {}

    public function check(LoginAttempt $attempt, array $options = []): ?CheckResult
    {
        if (! $attempt->ipAddress()) {
            return null;
        }

        return $this->isDatacenter($attempt->ipAddress())
            ? CheckResult::make('Login from a datacenter IP')
            : null;
    }
}
```

Register it under `custom_checks` or a preset. Checks resolve through the
container, so constructor injection works. Keep reasons user-safe: they are
stored and can appear in notification emails.

Use `AttemptHistory` for trusted history rather than querying ad hoc. Its helpers
include `isFirstSuccessfulLogin()`, `hasDevice()`, `hasIp()`, `hasCountry()`,
`lastWithCoordinates()`, `otherCountriesWithin()`,
`failedAttemptsForUser()`, `distinctIdentifiersFromIp()`, `successfulHours()`,
and `successfulCount()`. Failed and blocked attempts are excluded from trusted
history. A check must not perform actions or mutate the attempt.

## Presets

The contract is `Bkhim\Geolocation\Contracts\SecurityPreset`:

```php
public function checks(): array;        // class => points|false
public function thresholds(): array;    // ['medium' => 40, 'high' => 70]
public function onMediumRisk(): array;  // action class-strings or instances
public function onHighRisk(): array;
public function forAttempt(LoginAttempt $attempt): static;
```

Extend `DefaultPreset` when you want config defaults plus a few overrides;
implement the contract directly when the policy is fully app-owned. Actions run
in array order. If an action blocks, put it last.

Preset selection:

- `login_security.preset` is the default class.
- `LoginSecurity::determinePresetUsing(fn (LoginAttempt $a) => ...)` can return
  a class-string or an instance per attempt.
- `LoginSecurity::presetFor($attempt)` resolves the preset without scoring.

`NonePreset` is a special case: no lookup, checks, score, or actions, and only
`LoginAttemptRecorded` fires. Do not use an empty custom preset as a substitute
when you want to skip everything; an empty preset still performs the location
lookup and assigns a low level.

## Choosing weights

Overlapping signals can stack: a login from a new country in a new device may
trigger new-device, new-IP, new-country, multiple-countries, and
impossible-travel together. Set weights against the high threshold with that in
mind. VPNs, corporate egress, and legitimate travel produce country changes.
Test the combined score, not each check in isolation.
