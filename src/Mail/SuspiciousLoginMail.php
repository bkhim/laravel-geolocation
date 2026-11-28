<?php

namespace Bkhim\Geolocation\Mail;

use Bkhim\Geolocation\Models\LoginAttempt;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SuspiciousLoginMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public LoginAttempt $loginAttempt) {}

    public function build(): self
    {
        return $this->subject('New sign-in to your account')
            ->markdown('geolocation::mail.suspicious-login');
    }
}
