# Upgrading an existing install

This guide is for an app that already uses `bkhim/laravel-geolocation` and is
upgrading to v4.8. A fresh install can follow the install section of the main
skill instead.

## The important behavior change

v4.8 is **enabled by default**. After upgrading the code and running the new
migration:

- Every successful `Login` event is recorded and scored.
- Medium-risk logins run the medium actions.
- High-risk logins run the high actions.
- The default actions only write an audit log.
- No email is sent and no login is blocked unless you add `NotifyUserAction` /
  `BlockLoginAction`.

Existing geolocation APIs, traits, events, commands, and config keys are
unchanged, but the new login-security pipeline starts working as soon as it is
migrated. The default actions only write an audit log, so no user email or login
block happens on the first deployment. Add `NotifyUserAction` when you are ready
for emails; use a rollout mode below if you want to defer even recording.

## Choose a rollout mode

| Goal | Setting |
|---|---|
| Do not record anything yet | `GEOLOCATION_LOGIN_SECURITY_ENABLED=false` |
| Record and score, but run no actions (recommended first step) | `'preset' => MonitorOnlyPreset::class` |
| Record only, with no lookup/score/actions | `'preset' => NonePreset::class` |
| Full default behavior | Leave the defaults |

`MonitorOnlyPreset` is the safest first step for an existing app: it exercises
the checks and stores scores so you can inspect them, without emailing users or
blocking logins. `NonePreset` skips fingerprints and locations, so switching
from it to a scoring preset later can make known devices look new. Prefer
`MonitorOnlyPreset` if you plan to enable checks.

`GEOLOCATION_LOGIN_SECURITY_ENABLED=false` disables only the automatic
listeners; explicit `LoginSecurity::recordSuccessfulLogin()` calls still work.

## Upgrade steps

1. Check the current version and config:

   ```bash
   composer show bkhim/laravel-geolocation
   php artisan config:show geolocation/login_security
   ```

2. Update the package:

   ```bash
   composer update bkhim/laravel-geolocation
   ```

3. Publish the new migration only. Do not republish the whole config unless you
   intend to overwrite local customisations:

   ```bash
   php artisan vendor:publish --tag=geolocation-migrations
   php artisan migrate
   ```

   The only new table is `geolocation_login_attempts`. Existing migrations use
   `Schema::hasTable()` guards, so republishing them is safe. The new migration
   is additive and reversible; it does not alter `user_login_locations` or the
   blocklist.

4. Clear and rebuild cached config if the app uses it:

   ```bash
   php artisan config:clear
   php artisan config:cache   # production
   ```

5. If the app runs Octane, RoadRunner, Swoole, or another long-lived worker,
   restart the workers so the new listeners/config are loaded.

6. Verify:

   ```bash
   php artisan geolocation:audit
   php artisan geolocation:cache info
   ```

   Then log in once. A row should appear in `geolocation_login_attempts` with a
   score and level. `LoginAttemptRecorded` fires for every attempt.

7. Roll out actions gradually. For example:

   - week 1: `MonitorOnlyPreset`, review scores and reasons;
   - week 2: default preset with notifications enabled;
   - later: add `BlockLoginAction` last for high risk, only after tuning
     thresholds and confirming the session guard behavior.

   If you later add `NotifyUserAction`, you can mute only the email while
   keeping scoring and logging with `login_security.notify.enabled=false`.

## Do I need to republish the config?

Usually no. `mergeConfigFrom()` merges the new top-level `login_security` key
into an older published `config/geolocation.php`, so the defaults are available
without republishing. Existing keys and local customisations are left alone.

Republish only when you want the documented block physically in your file:

```bash
php artisan vendor:publish --tag=geolocation-config --force
```

`--force` overwrites the published file. Diff it against your version first, or
copy just the `login_security` block by hand. Do not run
`geolocation:install --force` on an existing app unless you intend to overwrite
the config.

All new environment variables are optional; the config defaults work without
them.

## Coexistence with the old login history

`recordLoginLocation()` and the `user_login_locations` table are unchanged.
They are a separate history pipeline from `geolocation_login_attempts`. Keeping
both is fine (history vs. attempts), but do not record the same login manually
when automatic recording is already on; that creates duplicate attempts.

Existing listeners for `LoginLocationRecorded`, risk-score methods, MFA helpers,
and blocklist behavior are not replaced by this feature.

## Deploying code before the migration

Logins keep working. The manager checks for the table, skips writes, returns
`null`, and logs one warning naming the publish/migrate commands. Once the table
exists, normal recording starts; no code restart is required for standard
PHP-FPM. Long-lived workers should still be restarted after a deploy.

## Rollback

1. Disable the automatic feature in config/env and clear cached config.
2. Roll back the migration:

   ```bash
   php artisan migrate:rollback --step=1
   ```

   This drops `geolocation_login_attempts`. The migration's `down()` is
   reversible.
3. Redeploy the older code if needed. Older code does not know about the table,
   so dropping it is safe.

If you need the attempt data, export it before rolling back. Disabling the
feature first prevents new writes during the rollback window.

## Privacy and retention after upgrade

- Stored login IPs follow `user_trait.store_ip` and
  `user_trait.anonymization_mode` (`none`, `partial`, `full`).
- Failed-login identifiers are stored as SHA-256 hashes.
- The exact IP is kept in memory for reputation checks and is not persisted.
- `login_security.prune_after_days` defaults to 365. `geolocation:prune` and
  `model:prune` remove old attempts.
- If you use `full` anonymization, no IP hash is stored, so IP-based checks
  cannot match history.

## Post-upgrade checklist

- [ ] Package updated to v4.8.
- [ ] Migration published and run.
- [ ] Cached config cleared/rebuilt; long-lived workers restarted.
- [ ] `geolocation:audit` passes.
- [ ] One real login produced a scored attempt.
- [ ] `LoginAttemptRecorded` / `SuspiciousLoginDetected` behave as expected.
- [ ] If notifications are enabled, mail is configured; otherwise the default log-only actions are active.
- [ ] Retention/pruning scheduled.
- [ ] No duplicate recording from a manual call.
- [ ] Blocking, if enabled, is last in the high-risk action list and tested on a
      session guard.
