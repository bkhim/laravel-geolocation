# Traits, middleware, and privacy

## Traits

Put the traits on the authenticatable model:

```php
use Bkhim\Geolocation\Traits\HasGeolocationPreferences;
use Bkhim\Geolocation\Traits\HasGeolocationSecurity;

class User extends Authenticatable
{
    use HasGeolocationSecurity, HasGeolocationPreferences;
}
```

`HasGeolocationSecurity` includes `HasGeolocation`. Available methods:

| Method | Purpose |
|---|---|
| `recordLoginLocation(string $ip)` | Stores a `LoginHistory` row and fires `LoginLocationRecorded`. |
| `getLastLogin()` | Latest `LoginHistory` row. |
| `getLastLoginCountry()` | Country code from the latest row. |
| `isLoginFromNewCountry(string $ip)` | Compares the lookup country against history. |
| `isLoginFromNewCity(string $ip)` | Compares the lookup city against history. |
| `loginHistories()` | `HasMany` relation to the configured history model. |
| `getRiskScore(?string $ip)` | Returns `score`, `is_high_risk`, `threshold`, `triggers`, `trusted_country`. |
| `isHighRiskLogin(?string $ip)` | `getRiskScore()['is_high_risk']`. |
| `getLastLoginRiskLevel(?string $ip)` | `low`, `high`, or `critical`. |
| `requiresMfaDueToLocation(?string $ip)` | Compares the risk level with `security.risk_threshold`. |
| `getSuspiciousLoginCount()` | Proxy/Tor history count in the last 30 days. |

`recordLoginLocation()` is the older history pipeline. It writes
`user_login_locations` and does not create or score a `LoginAttempt`. The
automatic login-security pipeline writes `geolocation_login_attempts`. They can
coexist (history vs. attempts), but do not record the same login into both if
one row is enough for your use case.

Risk rules live under `geolocation.security.rules`; `trusted_countries` short
circuits the score to zero. `custom_rules` is a list of classes with a
`score($user, $details)` method. Unknown or missing provider data contributes no
trigger.

`HasGeolocationPreferences` adds `getDetectedTimezone()`, `getLocalCurrency()`,
`getTimezone()`, and `getCurrency()`. These delegate to the last login location
and fall back to app config.

## Middleware

The service provider registers four aliases automatically:

| Alias | Class | Behavior |
|---|---|---|
| `geo.allow:US,CA` | `GeoMiddleware` | Allow only listed countries/continents. |
| `geo.deny:CN,RU` | `GeoMiddleware` | Deny listed countries/continents. |
| `geo.ratelimit` / `geo.ratelimit:10,1` | `GeoRateLimitMiddleware` | Per-country throttling. |
| `geo.security` | `SecurityCheckMiddleware` | Blocks blocklisted or threat-flagged IPs. |

Continent codes such as `NA` and `EU` work in allow/deny lists. Country and
continent lists are comma-separated route parameters. `geo.allow` fails closed
on a lookup error; `geo.deny` fails open. Deny responses are configured under
`addons.middleware` (`abort`, `json`, `redirect`, status code, redirect target).

`geo.ratelimit` requires `addons.rate_limiting.enabled=true`. Limits accept an
integer or `['requests_per_minute' => n]`, with `*` as the default. The
middleware adds `X-RateLimit-*` and `Retry-After` headers. The country lookup
uses the default provider; a failure falls back to the `*` limit.

`geo.security` returns 403 for IPs on the package blocklist. When threat
intelligence is enabled it audits flagged IPs, and it also blocklists them when
`threat_intelligence.auto_block=true`. Inspect `SecurityCheckMiddleware` before
changing its response semantics.

## Anonymization and consent

`addons.anonymization` controls stored IPs:

```php
'addons' => [
    'anonymization' => [
        'enabled' => true,
        'mode' => 'partial',        // none | partial | full
        'gdpr_countries' => [],    // empty = apply everywhere
        'ipv6_mask' => 64,
    ],
],
```

- `enabled` is the master switch. When false, no masking is applied.
- An empty `gdpr_countries` applies the configured mode to every country;
  otherwise only listed countries are masked.
- `IpAnonymizer::mask()` forces masking, while `anonymize()` applies the policy
  (enabled and country scope). The user traits and login-security storage call
  `mask()` after checking the mode, so `gdpr_countries` does not narrow them.
- `full` stores no IP. The login-security pipeline then also stores no IP hash,
  which disables IP-based checks.

GDPR consent is configured under `addons.gdpr`; `LocationConsentManager` records
consent in a cookie and can expose consent routes. Do not claim consent is
legally sufficient on its own; the app owns its notices and lawful basis.

## Privacy rules for login attempts

- The stored `ip` follows `user_trait.store_ip` and
  `user_trait.anonymization_mode`.
- `ip_hash` is a SHA-256 of the exact IP for history matching; `full` mode
  stores neither the IP nor the hash.
- Failed-login identifiers are stored as `identifier_hash`, never plaintext.
- `LoginAttempt::$rawIp` and `ipAddress()` expose the exact IP in memory for
  reputation checks; `rawIp` is not persisted.
- Do not log raw request credentials, tokens, or the full `properties` payload.
- Notification emails include IP, city/country, user agent, and risk reasons;
  keep that in mind when choosing retention and anonymization.
