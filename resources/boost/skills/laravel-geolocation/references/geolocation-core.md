# Geolocation core

## Facade and manager

`Bkhim\Geolocation\Geolocation` is a facade over the `geolocation` singleton
(`GeolocationManager`). The common calls are:

```php
Geolocation::lookup($ip = null, $responseFilter = 'geo'); // GeolocationDetails
Geolocation::driver('ipinfo');                           // LookupInterface
Geolocation::clearCache($ip = null, $provider = null);   // bool
Geolocation::getCacheKey($ip, $provider = null);         // string
Geolocation::countries($locale = null);                  // country translations
```

`lookup()` uses the configured default provider unless fallback is enabled. When
fallback is enabled it tries the default provider and then
`fallback.order`, up to `fallback.max_attempts` additional providers. The last
provider exception is rethrown if every attempt fails. A provider error is not
silently converted into an empty location unless the provider itself does that.

The manager also exposes `app('geolocation')->getDetails($ip)` as an alias of
`lookup()`.

## GeolocationDetails

`Bkhim\Geolocation\GeolocationDetails` wraps provider data and normalises field
names across drivers. Useful getters:

| Area | Getters |
|---|---|
| Identity | `getIp()`, `isValid()`, `isIPv4()`, `isIPv6()` |
| Place | `getCity()`, `getRegion()`, `getCountry()`, `getCountryCode()`, `getContinent()`, `getContinentCode()`, `getPostalCode()` |
| Coordinates | `getLatitude()`, `getLongitude()`, `hasCoordinates()` |
| Localisation | `getTimezone()`, `getTimezoneOffset()`, `getCurrency()`, `getCurrencyCode()`, `getCurrencySymbol()` |
| Network | `getIsp()`, `getOrg()`, `getAsn()`, `getAsnName()`, `getConnectionType()`, `isMobile()` |
| Risk | `isProxy()`, `isTor()`, `isCrawler()` |
| Presentation | `getFormattedAddress()`, `getShortAddress()`, `getFullAddress()`, `getCountryFlag()`, `getCountryFlagEmoji()`, `getGoogleMapsLink()`, `getOpenStreetMapLink()`, `getAppleMapsLink()` |

Coordinates of `0,0` are valid; check `null`, not truthiness. Risk and network
fields depend on the provider and plan; a `null` means "not reported", not
"false".

## Providers

Configure providers under `geolocation.providers`; choose the default with
`geolocation.drivers.default` (or `GEOLOCATION_DRIVER`). Each entry needs a
`driver` matching a registered factory.

| Key | Driver | Notes |
|---|---|---|
| `ipapi` | `ipapi` | Free tier; no key in the default config. |
| `ip2location` | `ip2location` | Requires an API key; fraud fields when the plan provides them. |
| `ipinfo` | `ipinfo` | Token optional for Lite; country-only on Lite. |
| `maxmind` | `maxmind` | Local GeoLite2/GeoIP2 database; no per-lookup network call. |
| `ipstack` | `ipstack` | Requires a key. |
| `ipgeolocation` | `ipgeolocation` | Requires a key; security fields when available. |
| `cloudflare` | `cloudflare` | Reads request headers; no external call. |
| `null` | `null` | Returns only the IP; never calls a service. |

`cloudflare` reads `CF-IPCountry`, `CF-IPCity`, `CF-Region`, `CF-IPLatitude`,
`CF-IPLongitude`, `CF-IPContinent`, `CF-Postal-Code` and `CF-Timezone` from the
current request. It is only trustworthy behind Cloudflare with trusted proxies
configured and an origin that rejects spoofed headers. City and coordinates
need Cloudflare's "Add visitor location headers" managed transform.

For a custom provider implement
`Bkhim\Geolocation\Contracts\LookupInterface::lookup($ip, $responseFilter)` and
return a `GeolocationDetails`. Register a provider entry whose `driver` matches
a factory method on `GeolocationManager` (for example `createMyProviderDriver`),
or extend the manager from a service provider. Package code resolves providers
through the manager, so the same cache and fallback behavior applies.

## Caching

```php
'cache' => [
    'enabled' => env('GEOLOCATION_CACHE_ENABLED', true),
    'ttl' => env('GEOLOCATION_CACHE_TTL', 86400),
    'sliding' => env('GEOLOCATION_CACHE_SLIDING', true),
    'store' => env('GEOLOCATION_CACHE_STORE'), // null = default store
    'prefix' => env('GEOLOCATION_CACHE_PREFIX', 'geolocation'),
    'tags' => ['enabled' => false, 'names' => ['geolocation', 'ip-lookup']],
],
```

Keys are `{prefix}:{provider}:{md5(ip)}`. Provider instances receive the cache
repository resolved from `cache.store`; `store` must be a configured cache store.

Sliding TTL uses `Cache::touch()` and is Laravel 13+ only. On Laravel 12 (or any
store without `touch()`) it falls back to the fixed TTL without error. Bulk
`clearCache()` without an IP requires tags plus a taggable store; otherwise it
returns `false` rather than flushing unrelated cache entries. Prefer
`clearCache($ip, $provider)` when you need deterministic invalidation.

## Failure handling

Provider HTTP failures raise `Bkhim\Geolocation\GeolocationException` (or the
provider-specific exception) after retries. Retry behavior is configured with
`geolocation.retry.attempts` and `geolocation.retry.delay`; the request timeout
is `geolocation.timeout`.

- `geo.allow` fails closed: if the lookup throws, the request is denied.
- `geo.deny` fails open: if the lookup throws, the request continues.
- `geo.ratelimit` falls back to the `*` limit if the country cannot be resolved.
- Login-security lookups catch lookup failures and continue without location
  data; location-dependent checks then pass.

Do not wrap every lookup in a broad `try/catch` that hides provider
misconfiguration. Catch only where the product requirement is to degrade
gracefully, and log the failure.
