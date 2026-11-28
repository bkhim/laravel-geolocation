<?php

namespace Bkhim\Geolocation\Providers;

use Bkhim\Geolocation\Contracts\LookupInterface;
use Bkhim\Geolocation\GeolocationDetails;

/**
 * Privacy driver: returns only the IP, never contacts an external service.
 */
class NullDriver implements LookupInterface
{
    public function lookup($ipAddress = null, $responseFilter = 'geo'): GeolocationDetails
    {
        return new GeolocationDetails([
            'ip' => $ipAddress ?: (request()?->ip()),
        ]);
    }
}
