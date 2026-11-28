<?php

namespace Bkhim\Geolocation\Fingerprinters;

use Bkhim\Geolocation\Contracts\DeviceFingerprinter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Distinguishes browsers with identical user agents using a long-lived,
 * HTTP-only cookie. Store the SHA-256 hash, never the raw cookie value.
 */
class CookieFingerprinter implements DeviceFingerprinter
{
    public function __construct(protected string $cookieName = 'geolocation_device') {}

    public function fingerprint(?Request $request = null): string
    {
        $request = $request ?? request();

        $value = $request?->cookie($this->cookieName);

        if (! is_string($value) || $value === '') {
            $value = Str::random(40);
            Cookie::queue($this->makeCookie($value));
        }

        return hash('sha256', $value);
    }

    protected function makeCookie(string $value)
    {
        $minutes = 60 * 24 * 365;
        $path = config('session.path', '/');
        $domain = config('session.domain');
        $secure = (bool) config('session.secure', false) || request()?->isSecure();

        return cookie(
            $this->cookieName,
            $value,
            $minutes,
            $path,
            $domain,
            $secure,
            true,
            false,
            'lax'
        );
    }
}
