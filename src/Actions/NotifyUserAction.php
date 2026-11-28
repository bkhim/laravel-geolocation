<?php

namespace Bkhim\Geolocation\Actions;

use Bkhim\Geolocation\Contracts\SecurityAction;
use Bkhim\Geolocation\Models\LoginAttempt;
use Illuminate\Support\Facades\Mail;

/**
 * Emails the account owner about a suspicious login.
 */
class NotifyUserAction implements SecurityAction
{
    public function handle(LoginAttempt $attempt): void
    {
        if (! config('geolocation.login_security.notify.enabled', true)) {
            return;
        }

        $user = $attempt->authenticatable;
        $email = $user?->email ?? null;

        if (! $email) {
            return;
        }

        $mailable = config(
            'geolocation.login_security.mailable',
            \Bkhim\Geolocation\Mail\SuspiciousLoginMail::class
        );

        try {
            Mail::to($email)->send(new $mailable($attempt));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
