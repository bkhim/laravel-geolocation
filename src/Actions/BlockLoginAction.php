<?php

namespace Bkhim\Geolocation\Actions;

use Bkhim\Geolocation\Contracts\SecurityAction;
use Bkhim\Geolocation\Events\LoginBlocked;
use Bkhim\Geolocation\Models\LoginAttempt;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Blocks the login: marks the attempt, logs the guard out and invalidates the
 * session. Must run last in a high-risk action list.
 */
class BlockLoginAction implements SecurityAction
{
    public function handle(LoginAttempt $attempt): void
    {
        $attempt->forceFill(['blocked' => true]);

        if ($attempt->exists) {
            $attempt->save();
        }

        LoginBlocked::dispatch($attempt);

        try {
            $guard = $attempt->guard ?: config('auth.defaults.guard');
            Auth::guard($guard)->logout();
        } catch (\Throwable $e) {
            report($e);
        }

        $request = request();

        if ($request && $request->hasSession()) {
            try {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // The Login event fires before SessionGuard::setUser(), so logging out
        // alone would still leave the current request authenticated. Throwing
        // aborts the login; Laravel converts this to a redirect with errors
        // (web) or a 422 JSON response (API).
        throw ValidationException::withMessages([
            config('geolocation.login_security.block.error_key', 'email') => [
                config(
                    'geolocation.login_security.block.message',
                    'This sign-in was blocked for security reasons.'
                ),
            ],
        ]);
    }
}
