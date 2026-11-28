# AGENTS.md

Guidance for coding agents working in this repository. This is the
`bkhim/laravel-geolocation` Composer package, not an application.

## Read first

- Package-wide agent rules: `resources/boost/guidelines/geolocation.blade.php`
- Geolocation skill: `resources/boost/skills/laravel-geolocation/SKILL.md`
- Login-security skill: `resources/boost/skills/detecting-suspicious-logins/SKILL.md`
- Public docs: `docs/`, especially `docs/security/login-security.md`,
  `docs/upgrading.md`, and `docs/testing.md`
- Current release notes: `CHANGELOG.md`

These Boost files are shipped to package consumers. Keep them accurate when the
public API changes; `tests/Unit/Boost/SkillTest.php` validates their structure.

## Validation

```bash
vendor/bin/pest --ci          # full suite
composer audit                # dependency advisories
composer validate --no-check-publish
```

The package supports Laravel 12–13 and PHP 8.2–8.5. CI resolves Laravel 12 on
PHP 8.2 and Laravel 13 on newer PHP versions, so guard Laravel 13-only APIs
(for example `Cache::touch()`).

For integration checks, `/var/www/laravel-test-project` consumes this package
through a path repository:

```bash
cd /var/www/laravel-test-project
php artisan test
php artisan geo:selftest
```

Do not rely on live provider calls. Use `Http::fake()`, `Mail::fake()`,
`Event::fake()`, cache/time helpers, and `login_security.geolocation.driver=null`
unless the test is specifically about location data. Never put real API keys in
tests, docs, or examples.

## Change rules

- Do not edit migrations that may have run in production. Add a new migration
  with a reversible `down()` and indexes for queried columns.
- Keep the existing geolocation API, traits, events, commands, and config keys
  backwards compatible. Login security is additive.
- Prefer config, contracts, and application-owned classes over vendor edits.
- Do not combine automatic auth-event recording with manual
  `recordSuccessfulLogin()` for the same login.
- The default login-security actions only write an audit log; notifications and
  blocking are opt-in. `BlockLoginAction` aborts `Auth::attempt()` via a
  validation exception and only works for session guards.
- Keep `README.md`, `docs/`, `CHANGELOG.md`, `.env.example`, and the Boost
  guideline/skill files in sync with behavior changes.
- Do not commit or push unless explicitly asked.
