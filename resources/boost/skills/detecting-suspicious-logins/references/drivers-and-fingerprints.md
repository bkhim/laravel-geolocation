# Drivers and fingerprints

## Geolocation for login attempts

```php
'geolocation' => [
    'driver' => env('GEOLOCATION_LOGIN_SECURITY_GEO_DRIVER', 'default'),
    'cache_ttl' => env('GEOLOCATION_LOGIN_SECURITY_GEO_TTL', 604800),
],
```

| Value | Behavior |
|---|---|
| `default` | Uses `app('geolocation')->lookup($ip)`, including the package's configured provider, fallback, and lookup cache. |
| `cloudflare` | Reads `CF-IPCountry` and visitor location headers from the current request. No external request. Not cached. |
| `null` (or unset) | Disables lookups. No external request. Location fields stay empty and location checks pass. |
| any provider key | Uses `app('geolocation')->driver($key)->lookup($ip)` and caches the result by provider/IP. |

`LoginSecurity::locate($ip)` returns `?GeolocationDetails`:

- Invalid IPs and private/reserved ranges return `null`.
- Successful lookups are cached in memory per request and in the cache store for
  `cache_ttl` seconds (except `cloudflare`).
- Lookup failures are reported and return `null`; login continues.
- `cloudflare` trusts request headers, so it is only valid behind Cloudflare with
  trusted proxies configured and spoofed headers rejected at the origin. City
  and coordinates require the "Add visitor location headers" managed transform.

The default provider may send public IPs to a third party. Choose `null` when
that is not acceptable, or a local MaxMind database. Selecting a location driver
does not add checks; it only supplies data to existing location checks.

## IP reputation

```php
'ip_reputation' => [
    'driver' => env('GEOLOCATION_LOGIN_SECURITY_REPUTATION_DRIVER', 'null'),
    'cache_ttl' => env('GEOLOCATION_LOGIN_SECURITY_REPUTATION_TTL', 86400),
    'tor' => [
        'list_url' => env('GEOLOCATION_TOR_LIST_URL', 'https://check.torproject.org/torbulkexitlist'),
    ],
],
```

| Value | Behavior |
|---|---|
| `null` | No reputation data; `isThreat()` returns false without an HTTP call. |
| `tor` | Downloads the Tor bulk exit list, caches the list for 6 hours, and matches the IP. No API key. |
| `abuseipdb` | Uses `ThreatIntelligenceService` and the existing AbuseIPDB configuration/key and confidence threshold. |

`Services\IpReputation\IpReputationManager::isThreat($ip)` caches the boolean per
driver and IP for `cache_ttl` (including negative results). `details($ip)` calls
the driver directly and is not cached, so avoid calling it on every request.
The manager does not filter private/reserved IPs; reputation checks are intended
for public client IPs.

Remote-failure behavior is "no evidence", not "block". A missing key, timeout,
or failed download yields false, and the login proceeds. Do not turn a
reputation outage into an outage of your login flow.

Selecting a driver does not by itself add `IpReputationCheck` to a custom preset.
The default checks list contains `IpReputationCheck`, which always passes with
the `null` driver; selecting `tor` or `abuseipdb` activates it there. A custom
preset that omits the check stays unaffected.

Custom drivers implement `Contracts\IpReputationDriver` with `isThreat(string
$ip): bool` and `details(string $ip): ?array`. The manager maps only `null`, `tor`,
and `abuseipdb`; for another source, add the driver to `IpReputationManager` or
call it from a custom check.

## Device fingerprints

The configured class implements `Contracts\DeviceFingerprinter`:

```php
public function fingerprint(?Illuminate\Http\Request $request = null): string;
```

It resolves through the container, so constructor dependencies work. The value
is stored in `device_fingerprint` (a 64-character SHA-256 hash for the built-ins).

### `UserAgentFingerprinter` (default)

- Lowercases and trims the user agent.
- Removes dotted version numbers (`120.0.6099.109`) so minor browser updates do
  not look like a new device.
- SHA-256 hashes the result.
- Empty user agents all share one fingerprint.
- Works on stateless APIs and routes without cookies.
- Identical browser/OS user agents share a fingerprint.

### `CookieFingerprinter`

- Reads a long-lived HTTP-only cookie (`geolocation_device` by default).
- Creates and queues a random cookie when missing; the current attempt uses the
  new value.
- Stores only the SHA-256 hash of the cookie value.
- Cookie is valid for one year, `SameSite=Lax`, `Secure` on HTTPS or when
  `session.secure` is enabled.
- Requires the `web` middleware group: `EncryptCookies` and
  `AddQueuedCookiesToResponse`. Never exclude this cookie from encryption.
- Clearing cookies creates a new identity; copying a cookie copies the identity.

Switch with:

```php
'device_fingerprinter' => \Bkhim\Geolocation\Fingerprinters\CookieFingerprinter::class,
```

Changing the fingerprinter or its algorithm changes existing fingerprints and
can flag every returning user's next login as a new device. Plan a migration or
start with `MonitorOnlyPreset` after such a change.

## Custom model

```php
'model' => \App\Models\LoginAttempt::class,
```

The class must extend `Bkhim\Geolocation\Models\LoginAttempt`. Set its own
`$table`, connection, casts, relations, or scopes there. The manager creates the
configured model, uses it for writes, and passes it to checks, actions, and
events. Query the same configured class in application code. Schedule
`model:prune` with that class.

A custom table must exist before enabling login security; the manager checks for
the model's table and skips writes with a warning if it is missing.

## Privacy summary

- A successful attempt stores the anonymized IP (or none), an IP hash for
  history, country/continent/city/region, coordinates, fingerprint, user agent,
  guard, score, level, reasons, and properties.
- Failed attempts store the IP per policy, the user agent, and a hashed
  identifier; they do not perform a location lookup or store a fingerprint.
- `rawIp` is transient memory only. It is not in `$fillable`, is not saved, and
  is used by `IpReputationCheck`.
- `properties` is app-controlled JSON. Never put credentials, raw tokens, or
  sensitive personal data there.
- Notification content includes location and device data. Apply retention and
  redaction consistent with your privacy policy.
