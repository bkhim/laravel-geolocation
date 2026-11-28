<?php

namespace Bkhim\Geolocation\Contracts;

use Bkhim\Geolocation\Models\LoginAttempt;

/**
 * A single suspicious-login signal.
 *
 * A check inspects a login attempt and either returns a CheckResult (flagging
 * the login) or null (nothing suspicious). It must not perform actions.
 */
interface SecurityCheck
{
    /**
     * @param  array<string, mixed>  $options  Per-check options from config
     */
    public function check(LoginAttempt $attempt, array $options = []): ?\Bkhim\Geolocation\Security\CheckResult;
}
