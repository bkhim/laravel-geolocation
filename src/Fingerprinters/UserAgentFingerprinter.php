<?php

namespace Bkhim\Geolocation\Fingerprinters;

use Bkhim\Geolocation\Contracts\DeviceFingerprinter;
use Illuminate\Http\Request;

/**
 * Hashes the user agent with version numbers removed, so browser updates do
 * not look like a new device.
 */
class UserAgentFingerprinter implements DeviceFingerprinter
{
    public function fingerprint(?Request $request = null): string
    {
        $request = $request ?? request();
        $userAgent = (string) ($request?->userAgent() ?? '');

        $normalised = strtolower($userAgent);
        $normalised = preg_replace('/\d+(?:\.\d+)+/', '', $normalised) ?? $normalised;
        $normalised = preg_replace('/\s+/', ' ', trim($normalised)) ?? $normalised;

        return hash('sha256', $normalised);
    }
}
