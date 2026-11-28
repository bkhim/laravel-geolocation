# Recording and history

## Automatic recording

When `login_security.enabled` and `auto_record` are both true, the service
provider listens to:

- `Illuminate\Auth\Events\Login`
- `Illuminate\Auth\Events\Failed`

The `Login` listener:

1. Returns when the feature is disabled.
2. Skips a remember-me re-authentication when `skip_remembered=true` (via
   `Auth::viaRemember()`).
3. Records at most once per request using a request attribute.
4. Calls `LoginSecurity::recordSuccessfulLogin($event->user, $event->guard)`.

The `Failed` listener extracts the attempted identifier from
`email`, `username`, `name`, or the first credential value, then records a failed
attempt with a SHA-256 identifier hash.

Automatic recording covers Breeze, Jetstream, Fortify, and custom session login
controllers that fire the standard events. It does not cover stateless token
issuance: call the facade manually there.

## Manual methods

```php
use Bkhim\Geolocation\Facades\LoginSecurity;
use Illuminate\Http\Request;

$attempt = LoginSecurity::recordSuccessfulLogin(
    user: $user,                 // object or null
    guard: 'web',                // recorded name, not authentication
    request: $request,           // defaults to the current request
    properties: ['source' => 'password'],
);

$failed = LoginSecurity::recordFailedLogin(
    user: null,                  // may be null for an unknown account
    identifier: $request->input('email'),
    guard: 'web',
    request: $request,
    properties: [],
);

$preview = LoginSecurity::assess($candidateAttempt);
$location = LoginSecurity::locate($request->ip());
$preset = LoginSecurity::presetFor($candidateAttempt);
```

Behavior:

- `recordSuccessfulLogin()` looks up location, creates and saves the attempt,
  dispatches `LoginAttemptRecorded`, scores it, saves the score, then dispatches
  `SuspiciousLoginDetected` and runs actions when suspicious.
- `recordFailedLogin()` saves the attempt and dispatches
  `LoginAttemptRecorded`. It does not look up location or score.
- Both return `null` when the attempts table is missing. They do not throw on a
  missing table.
- `assess()` selects the preset (or uses the supplied one), mutates and returns
  the attempt, and does not save, dispatch, or run actions. With `NonePreset`,
  score/level/reasons are set to `null`. Checks may still perform cached
  reputation lookups; "assess" means no persistence or response actions, not
  necessarily zero I/O.
- `determinePresetUsing()` applies to automatic and manual successful records and
  to `assess()`. It does not apply to failed records.
- `enabled=false` only disables the automatic listeners; manual calls still work.
- Do not combine automatic and manual recording for the same login.

### Dry assessment with location and fingerprint

```php
use Bkhim\Geolocation\Facades\LoginSecurity;

$model = config('geolocation.login_security.model');
$location = LoginSecurity::locate($request->ip());

$attempt = new $model([
    'successful' => true,
    'guard' => 'web',
    'ip' => $request->ip(),
    'user_agent' => $request->userAgent(),
    'device_fingerprint' => app(\Bkhim\Geolocation\Contracts\DeviceFingerprinter::class)
        ->fingerprint($request),
    'country_code' => $location?->getCountryCode(),
    'city' => $location?->getCity(),
    'latitude' => $location?->getLatitude(),
    'longitude' => $location?->getLongitude(),
]);

$attempt->created_at = now();
$attempt->authenticatable()->associate($user);

LoginSecurity::assess($attempt);

if ($attempt->isSuspicious()) {
    // Require MFA, refuse a token, or continue.
}
```

`assess()` does not fill IP hashes or fingerprints for you; provide the data the
checks need. If you want the full pipeline (lookup, hash, score, events,
actions), use `recordSuccessfulLogin()`.

## Properties

`properties` is a JSON column for app context such as tenant, auth method, or
token name. It is stored as-is and exposed as an array cast:

```php
$attempt = LoginSecurity::recordSuccessfulLogin(
    $user,
    'api',
    $request,
    ['token_name' => 'mobile', 'tenant_id' => tenant('id')],
);

$attempt->properties['token_name'] ?? null;
```

Never store passwords, raw tokens, session IDs, or sensitive personal data.
Properties are not automatically used to scope history; add your own checks if
tenant isolation matters.

## Querying history

Use the configured model class:

```php
use Bkhim\Geolocation\Models\LoginAttempt;

$recent = LoginAttempt::query()
    ->whereMorphedTo('authenticatable', $user)
    ->successful()
    ->latest()
    ->limit(10)
    ->get();

$suspicious = LoginAttempt::query()->suspicious()->latest()->get();
```

- `successful()` means credentials authenticated, even if an action later
  blocked the attempt.
- `suspicious()` filters medium/high risk.
- `isSuccessful()`, `isSuspicious()`, `isHighRisk()`, and `isBlocked()` are the
  instance equivalents.
- `reasonMessages()` returns the human-readable reasons.
- `ipAddress()` returns the transient exact IP when present, otherwise the
  stored (possibly masked) IP.
- `authenticatable()` is a morph relation. History belongs to the user model and
  ID across guards; it is not tenant-scoped automatically.

## Retention

```env
GEOLOCATION_LOGIN_SECURITY_PRUNE_DAYS=365
```

```bash
php artisan geolocation:prune                 # attempts + history + expired blocks
php artisan geolocation:prune --keep-attempts # keep attempts
php artisan geolocation:prune --dry-run
```

Or schedule Laravel's pruner:

```php
Schedule::command('model:prune', [
    '--model' => [\Bkhim\Geolocation\Models\LoginAttempt::class],
])->daily();
```

The package does not schedule pruning. Aggressive retention removes the trusted
history that new-device, new-IP, new-country, travel, and time checks depend on.

## Test recipes

```php
use Bkhim\Geolocation\Facades\LoginSecurity;
use Bkhim\Geolocation\Models\LoginAttempt;
use Illuminate\Support\Facades\Http;

config([
    'geolocation.login_security.geolocation.driver' => 'null',
    'geolocation.login_security.checks' => [],
    'geolocation.login_security.custom_checks' => [
        \App\Security\AlwaysFlagCheck::class => 100,
    ],
    'geolocation.login_security.actions' => ['medium' => [], 'high' => []],
]);

$request = \Illuminate\Http\Request::create('/login', 'POST', [], [], [], [
    'REMOTE_ADDR' => '8.8.8.8',
    'HTTP_USER_AGENT' => 'Mozilla/5.0 Test',
]);

$attempt = LoginSecurity::recordSuccessfulLogin($user, 'web', $request);

expect($attempt)->toBeInstanceOf(LoginAttempt::class)
    ->and($attempt->risk_level)->toBe(LoginAttempt::LEVEL_HIGH);

Http::fake([
    'check.torproject.org/*' => Http::response("1.2.3.4\n"),
]);
```

- Set the geo driver to `null` for unrelated tests; it avoids network calls and
  is deterministic.
- Use `Http::fake()` for Tor/AbuseIPDB and provider calls.
- Freeze time (`Carbon::setTestNow()`) for window and unusual-hour tests.
- Fake mail/events and assert the row, score, reasons, and dispatched events.
- Create `geolocation_login_attempts` in the test database if you do not run the
  package migration. The manager skips writes when the table is absent.
- Never call live providers in CI and never put real API keys in test files.
