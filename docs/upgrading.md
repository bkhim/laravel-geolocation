# Upgrading Guide

Migration guides for upgrading between versions.

## Upgrading to v4.8

v4.8 adds **automatic suspicious-login detection** (login attempts, risk
scoring, fingerprints, actions, events). Existing geolocation features are
unchanged; the upgrade is additive and backwards compatible.

> **Login security is enabled by default, but the default actions only write
> an audit log.** After you upgrade and run the migration, successful logins
> are recorded and scored. The package does **not** email users or block logins
> unless you add `NotifyUserAction` / `BlockLoginAction`. This keeps an upgrade
> from surprising users or locking anyone out.

### Recommended rollout for existing apps

1. Deploy with the defaults or `'preset' => MonitorOnlyPreset::class`.
2. Publish and run the migration and clear cached config.
3. Review the score and reasons in `geolocation_login_attempts` / the audit log
   for a few days.
4. Add `NotifyUserAction` to medium/high risk when you are ready for emails.
5. Add `BlockLoginAction` last for high risk only after tuning.

### 1. Update the package

```bash
composer update bkhim/laravel-geolocation
```

### 2. Publish and run the new migration (required)

The package adds one table: `geolocation_login_attempts`.

```bash
php artisan vendor:publish --tag=geolocation-migrations
php artisan migrate
```

Existing migrations use `Schema::hasTable()` guards, so publishing them again is
safe. The new table is additive; nothing existing is altered or dropped.

### 3. Clear cached config (required if you run `config:cache`)

```bash
php artisan config:clear
# production:
php artisan config:cache
```

`mergeConfigFrom()` only merges top-level keys. The new `login_security` block
is therefore available automatically even with an older published
`config/geolocation.php`; republish only if you want the documented defaults in
your own file:

```bash
php artisan vendor:publish --tag=geolocation-config --force
```

> Republishing overwrites your customised config. Prefer adding the
> `login_security` block manually, or diff the published file first.

### 4. Verify

```bash
php artisan geolocation:audit
php artisan geolocation:cache info
```

Then log in once. A row should appear in `geolocation_login_attempts` with a
score and level. `LoginAttemptRecorded` fires for every attempt.

### Safety if you deploy code before running the migration

The auth listeners check for the table before writing and log one warning:

```
Geolocation login security is enabled but the login_attempts table is missing.
Run: php artisan vendor:publish --tag=geolocation-migrations && php artisan migrate
```

Logins continue to work normally. Once migrated, no restart is needed in normal
PHP-FPM setups; clear the config cache if you cached it. Restart Octane,
RoadRunner, Swoole, or other long-lived workers so the new listeners load.

### Opting out or observing first

To defer the feature entirely:

```env
GEOLOCATION_LOGIN_SECURITY_ENABLED=false
```

This disables the automatic `Login`/`Failed` listeners. Manual calls through
`LoginSecurity::recordSuccessfulLogin()` / `recordFailedLogin()` still work.

To record and score without the audit log or any other action:

```php
'preset' => \Bkhim\Geolocation\Presets\MonitorOnlyPreset::class,
```

The default actions only write an audit log. They never email or block a login.
To enable notifications, append `NotifyUserAction`; to block, append
`BlockLoginAction` last:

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

If you add `NotifyUserAction`, you can mute only the email while keeping the
score and other actions:

```env
GEOLOCATION_LOGIN_SECURITY_NOTIFY=false
```

or only record:

```php
'preset' => \Bkhim\Geolocation\Presets\NonePreset::class,
```

`NonePreset` also skips fingerprints and location lookups. Prefer
`MonitorOnlyPreset` if you may enable checks later; otherwise existing devices
can look new.

### If you already call `recordLoginLocation()`

That trait method writes to `user_login_locations` and is unchanged. The new
pipeline writes to `geolocation_login_attempts`. They do not double-score.
Choose one for your security decisions, or keep both (history vs attempts).

### Rollback

```bash
php artisan migrate:rollback --step=1
```

This drops `geolocation_login_attempts` (its `down()` is reversible). Disable
`login_security` if you roll back before redeploying older code.

### Retention and privacy

- `GEOLOCATION_LOGIN_SECURITY_PRUNE_DAYS` (default 365) controls attempt
  retention. `geolocation:prune` and `model:prune` both remove old attempts.
- Stored login IPs follow `user_trait.anonymization_mode`; failed identifiers
  are stored only as SHA-256 hashes.
- Use `GEOLOCATION_LOGIN_SECURITY_GEO_DRIVER=null` for fully offline lookups.

### New environment variables (all optional)

```env
GEOLOCATION_LOGIN_SECURITY_ENABLED=true
GEOLOCATION_LOGIN_SECURITY_AUTO_RECORD=true
GEOLOCATION_LOGIN_SECURITY_SKIP_REMEMBERED=true
GEOLOCATION_LOGIN_SECURITY_MEDIUM_THRESHOLD=40
GEOLOCATION_LOGIN_SECURITY_HIGH_THRESHOLD=70
GEOLOCATION_LOGIN_SECURITY_GEO_DRIVER=default
GEOLOCATION_LOGIN_SECURITY_REPUTATION_DRIVER=null
GEOLOCATION_LOGIN_SECURITY_PRUNE_DAYS=365
GEOLOCATION_LOGIN_SECURITY_NOTIFY=true
GEOLOCATION_LOGIN_SECURITY_BLOCK_FIELD=email
GEOLOCATION_LOGIN_SECURITY_BLOCK_MESSAGE="This sign-in was blocked for security reasons."
```

### Breaking changes

None. Existing classes, events, traits, commands and config keys keep working.

## Upgrading to v4.7


### Behaviour changes

- **Addon flags now read `.env`.** `GEOLOCATION_MIDDLEWARE_ENABLED`,
  `GEOLOCATION_RATE_LIMITING_ENABLED`, `GEOLOCATION_ANONYMIZATION_ENABLED`,
  `GEOLOCATION_GDPR_ENABLED` and `GEOLOCATION_GDPR_ROUTES_ENABLED` were
  previously ignored because the config hard-coded `false`. If you relied on
  editing only the config file, nothing changes; if you set these env values,
  they now take effect.
- **IP anonymization semantics:** `enabled` is the master switch.
  `enabled=true` + empty `gdpr_countries` masks every IP; provide ISO codes to
  scope it. The packaged default list changed from EU-only to empty, so new
  installs mask everything when enabled.
- **Login IP storage** now uses the same configured `ipv4_mask` / `ipv6_mask`.
  Default IPv6 masking keeps a /64 instead of a /48.

### New configuration

```env
GEOLOCATION_ANONYMIZATION_IPV4_MASK=255.255.255.0
GEOLOCATION_ANONYMIZATION_IPV6_MASK=ffff:ffff:ffff:ffff:0000:0000:0000:0000
GEOLOCATION_ANONYMIZATION_PRESERVE_LOCAL=true
GEOLOCATION_ANONYMIZATION_COUNTRIES=
GEOLOCATION_SECURITY_EVENTS_ENABLED=true
GEOLOCATION_THREAT_CACHE_TTL=3600
GEOLOCATION_THREAT_FAILURE_TTL=300
GEOLOCATION_GDPR_ROUTE_GIVE=/consent/accept
GEOLOCATION_GDPR_ROUTE_WITHDRAW=/consent/withdraw
```

### Upgrade steps

```bash
composer update bkhim/laravel-geolocation
php artisan vendor:publish --tag=geolocation-config --force
php artisan vendor:publish --tag=geolocation-migrations   # adds blocklist + continent/region
php artisan migrate
php artisan config:clear
```

### Command changes

- `geolocation:update-maxmind` now extracts and installs the database
  (`--edition`, `--force`).
- `geolocation:prune` also removes expired blocklist entries (`--days`,
  `--keep-blocks`).
- `geolocation:cache` honours the configured store; bulk clears still require
  cache tags.

## Upgrading to v4.3

### Changes

- Added IP2Location.io as the 6th provider (`ip2locationio` driver)
- Minimum PHP requirement is now 8.2
- Added `IP2LOCATION_ADDONS` environment variable
- Added support for Laravel 13

### Configuration Changes

If using IP2Location.io, add to your `.env`:

```env
GEOLOCATION_DRIVER=ip2locationio
GEOLOCATION_IP2LOCATIONIO_API_KEY=your_api_key_here
IP2LOCATION_ADDONS=domain,apikey,timezone,isp,usertype,protection,credit
```

### Method Changes

- `getConnectionType()` now returns standardized values: `dialup`, `broadband`, `corporate`, `datacenter`, `satellite`
- ASN format now includes `AS` prefix (e.g., `AS15169` instead of `15169`)

---

## Upgrading to v4.0

### Breaking Changes

- Namespace changed from `AdrianoRosa\Geolocation` to `Bkhim\Geolocation`
- Facade class renamed from `Geolocation` to `Bkhim\Geolocation\Geolocation`
- Service provider renamed

### Configuration Changes

Update your `config/geolocation.php`:

- Driver names remain the same: `ipapi`, `ipinfo`, `ipstack`, `ipgeolocation`, `maxmind`
- Environment variables changed to use `GEOLOCATION_` prefix

### Code Changes

Before:
```php
use AdrianoRosa\Geolocation\Facades\Geolocation;
$details = Geolocation::lookup();
```

After:
```php
use Bkhim\Geolocation\Geolocation;
$details = Geolocation::lookup();
```

### Facades

Update facade imports:

```php
// Before
use AdrianoRosa\Geolocation\Facades\IpAnonymizer;
use AdrianoRosa\Geolocation\Facades\LocationConsentManager;

// After
use Bkhim\Geolocation\Facades\IpAnonymizer;
use Bkhim\Geolocation\Facades\LocationConsentManager;
```

---

## Upgrading from v3.x

### Configuration

The v4.0 config structure is different. Publish a fresh config:

```bash
php artisan vendor:publish --provider="Bkhim\Geolocation\GeolocationServiceProvider" --tag=geolocation-config --force
php artisan migrate
```

### Provider Keys

All provider-specific environment variables now use `GEOLOCATION_` prefix:

```env
# Before
IPINFO_TOKEN=xxx
IPSTACK_KEY=xxx

# After
GEOLOCATION_IPINFO_ACCESS_TOKEN=xxx
GEOLOCATION_IPSTACK_ACCESS_KEY=xxx
```

---

## Troubleshooting

### Class not found errors

Ensure autoloader is updated:

```bash
composer dump-autoload
```

### Cache issues

Clear cache after upgrade:

```bash
php artisan config:clear
php artisan cache:clear
php artisan geolocation:cache clear
```
