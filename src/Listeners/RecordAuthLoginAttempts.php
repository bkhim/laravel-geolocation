<?php

namespace Bkhim\Geolocation\Listeners;

use Bkhim\Geolocation\Services\LoginSecurityManager;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Records login attempts from Laravel's own auth events, so the package works
 * with Breeze, Jetstream, Fortify and custom session login controllers.
 */
class RecordAuthLoginAttempts
{
    public function __construct(protected LoginSecurityManager $manager) {}

    public function handleLogin(Login $event): void
    {
        if (! $this->manager->enabled() || ! $this->manager->autoRecord()) {
            return;
        }

        if (config('geolocation.login_security.skip_remembered', true) && Auth::viaRemember()) {
            return;
        }

        // Guard against multiple Login events for the same request.
        $request = request();

        if ($request && $request->attributes->get('geolocation_login_recorded')) {
            return;
        }

        $request?->attributes->set('geolocation_login_recorded', true);

        try {
            if ($this->manager->hasRecentSuccessfulLogin($event->user, $event->guard)) {
                return;
            }

            $this->manager->recordSuccessfulLogin($event->user, $event->guard, $request);
        } catch (ValidationException $e) {
            // Deliberate BlockLoginAction rejection: do not swallow it.
            throw $e;
        } catch (\Throwable $e) {
            // Login security must never break authentication. Report a broken
            // table/schema and let the login complete without an attempt row.
            report($e);
        }
    }

    public function handleFailed(Failed $event): void
    {
        if (! $this->manager->enabled() || ! $this->manager->autoRecord()) {
            return;
        }

        $credentials = is_array($event->credentials ?? null) ? $event->credentials : [];
        $identifier = null;

        // Never fall back to reset($credentials): custom guards may put a
        // password or token first. Only known identifier keys are stored.
        foreach (['email', 'username', 'name', 'phone', 'login', 'identifier'] as $key) {
            if (isset($credentials[$key]) && is_scalar($credentials[$key])) {
                $identifier = (string) $credentials[$key];

                break;
            }
        }

        try {
            $this->manager->recordFailedLogin($event->user, $identifier, $event->guard, request());
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
