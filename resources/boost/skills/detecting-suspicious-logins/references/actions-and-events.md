# Actions and events

## When actions run

Actions run only for a successful login assessed as medium or high risk. Low
risk runs nothing. Medium runs only `onMediumRisk()`; high runs only
`onHighRisk()`, not both. Actions run in array order during the login request.
The shipped preset actions are `LogAction` only; `NotifyUserAction` and
`BlockLoginAction` are opt-in. The manager catches and reports action exceptions
so a mail or audit failure cannot break authentication.

Most action exceptions are caught and reported so a mail or audit failure
cannot break authentication. The deliberate exception is `BlockLoginAction`,
which throws a `ValidationException` after marking the attempt, logging out, and
invalidating the session; that rejects the login (redirect with errors for web,
422 for APIs). For other hard rejections, enforce them in the login controller,
a guard, or route middleware instead of throwing from an arbitrary action.

## Built-in actions

### `NotifyUserAction`

Sends the configured mailable to `$attempt->authenticatable->email`.

- Skips when `login_security.notify.enabled=false`.
- Skips deleted users and users without an email.
- Does not require `Notifiable`.
- `login_security.mailable` must accept a `LoginAttempt` constructor argument.
- `Mail::to(...)->send(...)` is synchronous by default. Implement
  `ShouldQueue` on your mailable (and run a worker) to move it off the request.
- Mail failures are reported, not thrown.

The default `SuspiciousLoginMail` uses the `geolocation::mail.suspicious-login`
Markdown view and includes time, IP, location, user agent, risk, and reasons.
To change content, point `mailable` at an application mailable, or extend the
package mailable and override `build()`:

```php
namespace App\Mail;

use Bkhim\Geolocation\Mail\SuspiciousLoginMail;

class LoginAlertMail extends SuspiciousLoginMail
{
    public function build(): self
    {
        return parent::build()->subject('Unusual sign-in to your account');
    }
}
```

Then set `'mailable' => App\Mail\LoginAlertMail::class`. The package does not
publish the Blade view in this release; create an application mailable if you
need a completely different template.

### `LogAction`

Writes `Suspicious login` with IP, user ID, guard, score, level, and reason
messages through `Contracts\AuditLoggerInterface`. The default logger is
`Services\AuditLogger`; bind your own implementation to change the destination.
Failures are reported.

### `BlockLoginAction`

- Marks the attempt `blocked` and saves it.
- Dispatches `LoginBlocked`.
- Logs out `$attempt->guard` (or the default guard).
- Invalidates the session and regenerates the CSRF token when a session exists.
- Throws `ValidationException` using `login_security.block.error_key` and
  `block.message`, so `Auth::attempt()` does not finish authenticating. Laravel
  turns it into a redirect with errors (web) or a 422 response (API).

It must be last. It does not revoke API tokens or terminate stateless guards.
For token APIs, record the attempt before issuing the token and check
`isSuspicious()` in the controller instead.

## Custom actions

```php
namespace App\Security;

use Bkhim\Geolocation\Contracts\SecurityAction;
use Bkhim\Geolocation\Models\LoginAttempt;

class SlackAlertAction implements SecurityAction
{
    public function handle(LoginAttempt $attempt): void
    {
        // Queue a job; do not make a synchronous HTTP call in the login request.
        \App\Jobs\SendLoginAlert::dispatch($attempt->getKey());
    }
}
```

Register it in a preset's `onMediumRisk()` / `onHighRisk()` arrays or under
`login_security.actions`. Actions resolve through the container, so constructor
injection works. Keep the action idempotent and defensive: it may run after a
retry or a duplicate event.

For notifications, an action can call
`$attempt->authenticatable?->notify(new LoginAlertNotification($attempt))`, but
that requires `Notifiable` on the user and app-owned channel/routing/queue
configuration. The `mailable` config does not apply to notifications.

## Events

All events live in `Bkhim\Geolocation\Events` and expose a public
`$loginAttempt` property.

| Event | When | Notes |
|---|---|---|
| `LoginAttemptRecorded` | After the attempt is saved. | Successful attempts are scored before this event. Failed attempts are unscored. |
| `SuspiciousLoginDetected` | Medium/high successful login, before actions. | Fires with `MonitorOnlyPreset`; never with `NonePreset`. |
| `LoginBlocked` | Inside `BlockLoginAction`, after marking blocked. | Before logout/session invalidation. |

Use listeners for audit, metrics, SIEM forwarding, or app notifications instead
of adding logging switches to the package. If a listener sends mail or calls a
remote service, queue it: it runs inside the login request.

Event order for a high-risk successful login:

```text
save attempt -> LoginAttemptRecorded
             -> SuspiciousLoginDetected
             -> actions in preset order
             -> LoginBlocked (if BlockLoginAction is present)
```

`LoginAttemptRecorded` is also dispatched for failed logins and `NonePreset`
logins, without a score.
