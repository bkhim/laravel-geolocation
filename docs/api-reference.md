# API Reference

Complete reference for all available methods.

## Geolocation Facade

### `lookup($ip = null)`

Look up location for an IP address or current visitor.

```php
$details = Geolocation::lookup();
$details = Geolocation::lookup('8.8.8.8');
```

### `driver($driver)`

Use a specific provider.

```php
$details = Geolocation::driver('ipapi')->lookup('8.8.8.8');
$details = Geolocation::driver('maxmind')->lookup('8.8.8.8');
```

### `clearCache(?string $ip = null, ?string $provider = null)`

Clear geolocation cache.

```php
// Clear one IP for one provider (works without cache tags)
Geolocation::clearCache('8.8.8.8', 'ipapi');

// Clear one IP for the default provider
Geolocation::clearCache('8.8.8.8');

// Clear every geolocation entry (requires cache tags + taggable store)
Geolocation::clearCache();
```

> Bulk clearing returns `false` when `cache.tags.enabled` is off, because the
> package will not flush an untagged shared cache.

### `getCacheKey(string $ip, ?string $provider = null)`

Get cache key for an IP.

```php
$key = Geolocation::getCacheKey('8.8.8.8');
// Returns: "{prefix}:ipapi:{md5}"

$key = Geolocation::getCacheKey('8.8.8.8', 'maxmind');
// Returns: "{prefix}:maxmind:{md5}"

// The prefix is configurable via GEOLOCATION_CACHE_PREFIX.
```

### `countries($locale = null)`

Return the bundled ISO country-code → name map.

```php
$countries = Geolocation::countries();      // ['US' => 'United States', ...]
$countries = Geolocation::countries('pt_BR');
```

### Console Commands

Cache management via artisan commands:

```bash
# Clear all geolocation cache
php artisan geolocation:cache clear

# Clear specific provider cache
php artisan geolocation:cache clear --provider=ipapi

# Clear specific IP cache
php artisan geolocation:cache clear --provider=ipapi --ip=8.8.8.8

# Show cache info
php artisan geolocation:cache info

# Warm up cache
php artisan geolocation:cache warm-up

# Optimize cache
php artisan geolocation:cache optimize
```

---

## LoginSecurity Facade

`Bkhim\Geolocation\Facades\LoginSecurity` (alias `LoginSecurity`) manages the
suspicious-login pipeline. The default actions only write an audit log;
notifications and blocking are opt-in.

### `recordSuccessfulLogin($user, $guard = null, $request = null, $properties = [])`

Records, locates, scores, dispatches events, and runs actions. Returns `null`
when the attempts table is missing.

```php
$attempt = LoginSecurity::recordSuccessfulLogin(
    $user,
    guard: 'api',
    request: $request,
    properties: ['token_name' => 'mobile'],
);

if ($attempt?->isSuspicious()) {
    // Require MFA, refuse a token, ...
}
```

### `recordFailedLogin($user = null, $identifier = null, $guard = null, $request = null, $properties = [])`

Stores a failed attempt with a SHA-256 identifier hash. Only known identifier
keys are used; passwords are never hashed or stored.

```php
LoginSecurity::recordFailedLogin(
    user: null,
    identifier: $request->input('email'),
    guard: 'web',
    request: $request,
);
```

### `assess(LoginAttempt $attempt, ?SecurityPreset $preset = null)`

Scores an attempt without saving, dispatching events, or running actions.

```php
$preview = LoginSecurity::assess($candidateAttempt);
$preview->risk_score;
```

### `locate(string $ip)`

Returns `?GeolocationDetails` for a public IP using the configured login-security
driver (`default`, `cloudflare`, `null`, or a provider key).

### `determinePresetUsing(Closure $resolver)`

Chooses a preset per attempt. Return a `SecurityPreset` instance or class-string;
return `NonePreset` to skip scoring instead of returning `null`.

```php
LoginSecurity::determinePresetUsing(fn ($attempt) => $shouldSkip
    ? \Bkhim\Geolocation\Presets\NonePreset::class
    : config('geolocation.login_security.preset'));
```

### `presetFor(LoginAttempt $attempt)`

Resolves the preset without scoring. `enabled()` and `autoRecord()` report the
current listener state.

---

## LoginAttempt Model

`Bkhim\Geolocation\Models\LoginAttempt` uses the
`geolocation_login_attempts` table by default. Configure a subclass with
`login_security.model`; history and pruning follow that model.

| Method / scope | Description |
|---|---|
| `successful()` | Successful authentication, even if later blocked |
| `suspicious()` | Medium or high risk |
| `isSuccessful()`, `isSuspicious()`, `isHighRisk()`, `isBlocked()` | Instance checks |
| `reasonMessages()` | Stored human-readable reasons |
| `ipAddress()` | Exact in-memory IP, otherwise the stored/masked IP |
| `authenticatable()` | Polymorphic user relation |
| `prunable()` | `MassPrunable` query using `prune_after_days` |

```php
$recent = LoginAttempt::query()
    ->whereMorphedTo('authenticatable', $user)
    ->successful()
    ->latest()
    ->limit(10)
    ->get();
```

`LoginAttemptRecorded`, `SuspiciousLoginDetected`, and `LoginBlocked` expose
`$loginAttempt`. See [Suspicious Login Detection](security/login-security.md)
and the [Events](features/events.md) reference.

## GeolocationDetails Methods

### Basic Location

| Method | Return Type | Description |
|--------|-------------|-------------|
| `getIp()` | `?string` | IP address |
| `getCity()` | `?string` | City name |
| `getRegion()` | `?string` | State/Province |
| `getCountry()` | `?string` | Country name |
| `getCountryCode()` | `?string` | ISO country code (e.g., 'US') |

### Coordinates

| Method | Return Type | Description |
|--------|-------------|-------------|
| `getLatitude()` | `?float` | Latitude |
| `getLongitude()` | `?float` | Longitude |

### Time & Timezone

| Method | Return Type | Description |
|--------|-------------|-------------|
| `getTimezone()` | `?string` | Timezone (e.g., 'America/New_York') |
| `getTimezoneOffset()` | `?int` | UTC offset in hours |

### Currency

| Method | Return Type | Description |
|--------|-------------|-------------|
| `getCurrency()` | `?string` | Currency name (e.g., 'US Dollar') |
| `getCurrencyCode()` | `?string` | Currency code (e.g., 'USD') |
| `getCurrencySymbol()` | `?string` | Currency symbol (e.g., '$') |

### Geographic

| Method | Return Type | Description |
|--------|-------------|-------------|
| `getContinent()` | `?string` | Continent name |
| `getContinentCode()` | `?string` | Continent code (e.g., 'NA') |
| `getPostalCode()` | `?string` | Postal/ZIP code |

### Network

| Method | Return Type | Description |
|--------|-------------|-------------|
| `getIsp()` | `?string` | ISP name |
| `getOrg()` | `?string` | Organization |
| `getAsn()` | `?string` | ASN (e.g., 'AS15169') |
| `getAsnName()` | `?string` | ASN organization name |
| `getConnectionType()` | `?string` | Connection type |
| `getHostname()` | `?string` | Reverse DNS |

### Security

| Method | Return Type | Description |
|--------|-------------|-------------|
| `isMobile()` | `?bool` | Is mobile connection |
| `isProxy()` | `?bool` | Is proxy/VPN |
| `isCrawler()` | `?bool` | Is bot/crawler |
| `isTor()` | `?bool` | Is Tor exit node |

### Utility

| Method | Return Type | Description |
|--------|-------------|-------------|
| `getFormattedAddress()` | `?string` | "City, State, Country" |
| `getShortAddress()` | `?string` | "City, CountryCode" |
| `getFullAddress()` | `?string` | "City, State PostalCode, CountryCode" |
| `getGoogleMapsLink()` | `?string` | Google Maps URL |
| `getOpenStreetMapLink()` | `?string` | OpenStreetMap URL |
| `getAppleMapsLink()` | `?string` | Apple Maps URL |
| `getCountryFlag()` | `?string` | Flag emoji (🇺🇸) |
| `getCountryFlagEmoji()` | `?string` | Alias of `getCountryFlag()` |
| `getCountryFlagUrl(int $width)` | `?string` | Flag CDN URL |
| `hasCoordinates()` | `bool` | Both lat/long present (0 is valid) |
| `toArray()` | `array` | All data as array |
| `isValid()` | `bool` | IP + country + coordinates present |

### Time

| Method | Return Type | Description |
|--------|-------------|-------------|
| `hasTimezone()` | `bool` | Has timezone data |
| `getCurrentTime()` | `?\DateTime` | Current time in location |
| `convertToLocalTime(\DateTimeInterface)` | `?\DateTime` | Convert time to local |

---

## Facades

### IpAnonymizer

```php
use Bkhim\Geolocation\Facades\IpAnonymizer;

// Applies the configured policy (enabled + country scope)
$anonymized = IpAnonymizer::anonymize('8.8.8.1');   // "8.8.8.0"

// Force masking regardless of policy (used by storage decisions)
$masked = IpAnonymizer::mask('8.8.8.1');            // "8.8.8.0"

// Inspect
IpAnonymizer::isEnabled();          // bool
IpAnonymizer::scope();              // "none" | "all" | "gdpr"
IpAnonymizer::shouldAnonymize($ip); // bool
```

### ThreatIntelligence

```php
use Bkhim\Geolocation\Facades\ThreatIntelligence;

ThreatIntelligence::checkIp('1.2.3.4');   // ?array (cached)
ThreatIntelligence::isThreat('1.2.3.4');  // bool
ThreatIntelligence::forget('1.2.3.4');    // clear the cached reputation
```

### LocationConsentManager

```php
use Bkhim\Geolocation\Facades\LocationConsentManager;

$needsConsent = LocationConsentManager::needsConsent($ip);
$hasConsent = LocationConsentManager::hasGivenConsent();
LocationConsentManager::giveConsent();
LocationConsentManager::withdrawConsent();
```

---

## Exceptions

### GeolocationException

```php
use Bkhim\Geolocation\GeolocationException;

try {
    $details = Geolocation::lookup('invalid-ip');
} catch (GeolocationException $e) {
    echo $e->getMessage();
}
```
