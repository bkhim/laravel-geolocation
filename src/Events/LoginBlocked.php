<?php

namespace Bkhim\Geolocation\Events;

use Bkhim\Geolocation\Models\LoginAttempt;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LoginBlocked
{
    use Dispatchable, SerializesModels;

    public function __construct(public LoginAttempt $loginAttempt) {}
}
