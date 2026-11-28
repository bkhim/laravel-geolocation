# Operations and upgrades

## Install

```bash
composer require bkhim/laravel-geolocation
php artisan geolocation:install
```

`geolocation:install` publishes `config/geolocation.php` and the migrations and
asks before running `migrate`. Options:

```bash
php artisan geolocation:install --force       # overwrite published files
php artisan geolocation:install --no-migrate  # publish only
```

Equivalent manual steps:

```bash
php artisan vendor:publish --tag=geolocation-config
php artisan vendor:publish --tag=geolocation-migrations
php artisan migrate
```

Set provider credentials in `.env` (for example
`GEOLOCATION_IPINFO_ACCESS_TOKEN`). Never commit them or paste them into an
agent conversation.

## Upgrading to v4.8

v4.8 adds automatic suspicious-login detection. Existing geolocation behavior,
traits, events, commands, and config keys keep working.

> **Login security is enabled by default, but the default actions only write
> an audit log.** Once the new migration has run, successful logins are recorded
> and scored. Nothing emails users or blocks logins unless you add
> `NotifyUserAction` / `BlockLoginAction`. This is the upgrade-safe default;
> use `MonitorOnlyPreset` or `GEOLOCATION_LOGIN_SECURITY_ENABLED=false` if you
> do not want attempts recorded yet.

Recommended rollout: observe with `MonitorOnlyPreset`, review scores, enable
notifications, then add `BlockLoginAction` last only after tuning. To silence
only email while keeping other actions, set
`GEOLOCATION_LOGIN_SECURITY_NOTIFY=false` (only applies when `NotifyUserAction`
is configured).

1. Update the package.

   ```bash
   composer update bkhim/laravel-geolocation
   ```

2. Publish and run the additive migration.

   ```bash
   php artisan vendor:publish --tag=geolocation-migrations
   php artisan migrate
   ```

   The only new table is `geolocation_login_attempts`. Existing migrations use
   `Schema::hasTable()` guards, so republishing is safe.

3. Clear cached config if the app runs `config:cache`.

   ```bash
   php artisan config:clear
   php artisan config:cache   # production
   ```

   `mergeConfigFrom()` merges the new top-level `login_security` key even with
   an older published config. Republish only to get the documented block, and
   diff first because `--force` overwrites local customisations.

4. Verify with `php artisan geolocation:audit`, then log in once. A scored row
   should appear in `geolocation_login_attempts`.

If code deploys before the migration, logins still work. The manager checks for
the table, returns `null` instead of writing, and logs one warning naming the
publish/migrate commands. Config and route caching are not affected.

To defer the automatic listeners without removing the feature:

```env
GEOLOCATION_LOGIN_SECURITY_ENABLED=false
```

Manual `LoginSecurity::recordSuccessfulLogin()` / `recordFailedLogin()` calls
still work. To record without actions, select `MonitorOnlyPreset`; to record only,
select `NonePreset` (which also skips fingerprints and location lookups).

Rollback is reversible:

```bash
php artisan migrate:rollback --step=1
```

This drops `geolocation_login_attempts`. Disable login security before
redeploying older code that does not know about the table.

## Commands

```bash
php artisan geolocation:audit
php artisan geolocation:cache info
php artisan geolocation:cache clear
php artisan geolocation:cache clear --provider=ipapi --ip=8.8.8.8
php artisan geolocation:update-maxmind
php artisan geolocation:prune --dry-run
```

`geolocation:prune` removes old `user_login_locations` rows
(`user_trait.login_history_retention_days`, default 30), old attempts
(`login_security.prune_after_days`, default 365), and expired IP blocks. Flags:

- `--days=` overrides the login-history retention.
- `--keep-blocks` keeps expired blocklist rows.
- `--keep-attempts` keeps all login attempts.
- `--dry-run` reports counts without deleting.

`model:prune` also works:

```php
Schedule::command('model:prune', [
    '--model' => [\Bkhim\Geolocation\Models\LoginAttempt::class],
])->daily();
```

The package does not schedule pruning for you. Aggressive pruning removes the
history that device and country checks rely on, making old devices look new.

## Cache and config operations

- Lookup cache keys are `{prefix}:{provider}:{md5(ip)}`.
- `clearCache()` without an IP needs cache tags; otherwise it returns `false`
  instead of flushing shared cache.
- Sliding TTL uses `Cache::touch()` and only works on Laravel 13+; Laravel 12
  uses the fixed TTL.
- Config values are read at request time, except event listeners and middleware
  aliases registered during provider boot. If you change
  `login_security.enabled`/`auto_record` at runtime in a long-lived worker,
  restart the worker; the listeners themselves still check the flags.

## Troubleshooting

| Symptom | Check |
|---|---|
| No login attempts recorded | `login_security.enabled` and `auto_record`; migration ran; the login fires Laravel's `Login` event. |
| One warning about a missing table | Publish and run the migration; logins still work meanwhile. |
| Every login looks like a new device | Fingerprinter changed, history pruned, or cookie fingerprinter used without the `web` middleware group/encrypted cookies. |
| Location checks never flag | `login_security.geolocation.driver` is `null`, IP is private/reserved, or the provider returned no country/coordinates. |
| IP reputation never flags | Driver is `null`, or the IP is not in the Tor list/above the AbuseIPDB threshold. Selecting a driver does not add the check. |
| High-risk login is not blocked | Default actions only log. Add `BlockLoginAction` last for high risk. |
| Blocked user still gets a redirect | `BlockLoginAction` must be in the high-risk action list. It marks the attempt, logs out, invalidates the session, and throws a `ValidationException` (`block.error_key` / `block.message`) so the login is rejected. Other action exceptions are caught and reported. |
| Config changes ignored | `config:cache` is stale, or the change is in a long-lived worker. |

## Testing checklist

- Set `login_security.geolocation.driver` to `null` for tests that do not test
  location data, and provide `REMOTE_ADDR`/`HTTP_USER_AGENT` on the request.
- Fake HTTP (`Http::fake()`) for Tor/AbuseIPDB and provider calls.
- Fake mail and events where appropriate; assert the attempt row and score.
- Freeze time for unusual-hour, impossible-travel, and window tests.
- Use `RefreshDatabase`/`DatabaseMigrations` and create the attempts table in
  the test suite if you do not run the package migration.
- Do not call live providers in CI. Do not put real API keys in test files.
