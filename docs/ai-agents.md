# AI Coding Agents

The package ships machine-readable guidance for coding agents, using the
[Laravel Boost](https://github.com/laravel/boost) convention. Agents can load
the skills automatically, or you can point them at the files directly.

## What ships

| Path | Purpose |
|---|---|
| `resources/boost/guidelines/geolocation.blade.php` | Short, high-signal rules added to the project's guidelines. |
| `resources/boost/skills/laravel-geolocation/SKILL.md` | Package-wide skill: install, lookup, providers, caching, traits, middleware, privacy, operations. |
| `resources/boost/skills/detecting-suspicious-logins/SKILL.md` | Focused skill for login scoring, presets, checks, actions, fingerprints, and reputation drivers. |
| `.../references/*.md` | Deeper references loaded only when the agent needs them. |

The login-security skill is named `detecting-suspicious-logins`, matching the
common Spatie skill name, so agents already familiar with that workflow can
transfer it. The API and namespace are this package's, not Spatie's.

## Install with Laravel Boost

If the app uses Laravel Boost:

```bash
php artisan boost:install
```

Select the package's guideline and skills when prompted. Boost discovers
`resources/boost` in installed packages; rerunning the installer (or
`php artisan boost:update`) refreshes the generated `AGENTS.md` / `CLAUDE.md`
and `.ai/skills` files after a package update.

## Use without Boost

Read the relevant skill file directly:

```text
vendor/bkhim/laravel-geolocation/resources/boost/skills/detecting-suspicious-logins/SKILL.md
```

The skill links to references under its own `references/` directory. Tell the
agent to read the skill before changing login security, and the reference file
that matches the task (checks, actions, drivers, recording).

## What the skills cover

`laravel-geolocation`:

- Installing, publishing, and upgrading without breaking existing apps.
- `Geolocation::lookup()`, provider selection, fallback, cache keys, and
  invalidation.
- User traits, geo middleware, risk scoring, and anonymization semantics.
- When a task belongs in the login-security skill instead.

`detecting-suspicious-logins`:

- Automatic recording from Laravel's `Login`/`Failed` events vs. manual
  recording for token APIs, and why not to do both.
- Presets, thresholds, scoring, per-login preset resolution, and the
  `NonePreset` / `MonitorOnlyPreset` choices.
- Every built-in check, its options, and how to write a custom check.
- Upgrading an existing v4.7 install: enabled-by-default behavior, migration and
  config-cache steps, rollout modes, rollback, and post-upgrade checks.
- Notifications, blocking semantics, custom actions, and event order.
- Device fingerprints, geolocation and IP-reputation drivers, privacy, model
  queries, retention, and test recipes.

## Agent rules of thumb

The shipped guidance reinforces these rules:

- Inspect the app's config and auth flow before changing behavior.
- Never put provider keys or credentials in code, prompts, tests, or logs.
- Do not edit vendor files or deployed migrations; use config, contracts, a new
  migration, or an application class.
- Do not combine automatic and manual recording for one login.
- The default actions only write an audit log; notifications and blocking are opt-in, and blocking is session-only.
- Use fakes for HTTP, mail, events, cache, and time in tests. Never call live
  providers from CI.
- After an upgrade, publish and run the additive migration, clear cached config,
  and verify with `php artisan geolocation:audit`.

When the package's public API changes, update the guideline and skill files in
the same change. `tests/Unit/Boost/SkillTest.php` checks the front matter,
skill names, and reference links. Contributors working in the package
repository should also read `AGENTS.md` for validation commands and change
rules.
