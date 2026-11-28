<?php

namespace Bkhim\Geolocation\Contracts;

use Bkhim\Geolocation\Models\LoginAttempt;

/**
 * Something that happens in response to a suspicious login.
 *
 * Actions run during the login request. Do slow work (mail, webhooks) on a
 * queue; blocking must happen last.
 */
interface SecurityAction
{
    public function handle(LoginAttempt $attempt): void;
}
