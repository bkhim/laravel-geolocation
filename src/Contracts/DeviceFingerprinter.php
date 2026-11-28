<?php

namespace Bkhim\Geolocation\Contracts;

use Illuminate\Http\Request;

/**
 * Turns a request into a stable device identifier.
 */
interface DeviceFingerprinter
{
    public function fingerprint(?Request $request = null): string;
}
