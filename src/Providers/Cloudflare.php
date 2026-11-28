<?php

namespace Bkhim\Geolocation\Providers;

use Bkhim\Geolocation\Contracts\LookupInterface;
use Bkhim\Geolocation\GeolocationDetails;

/**
 * Uses Cloudflare's visitor location headers (CF-IPCountry, ...) instead of an
 * external API. Requires the "Add visitor location headers" managed transform
 * and correctly configured trusted proxies.
 */
class Cloudflare implements LookupInterface
{
    public function lookup($ipAddress = null, $responseFilter = 'geo'): GeolocationDetails
    {
        $request = request();
        $ip = $ipAddress ?: $request?->ip();

        $country = $request?->header('CF-IPCountry');
        $latitude = $request?->header('CF-IPLatitude');
        $longitude = $request?->header('CF-IPLongitude');

        return new GeolocationDetails([
            'ip' => $ip,
            'countryCode' => $country,
            'country' => $country,
            'continent' => $request?->header('CF-IPContinent'),
            'continentCode' => $request?->header('CF-IPContinent'),
            'region' => $request?->header('CF-Region'),
            'city' => $request?->header('CF-IPCity'),
            'postalCode' => $request?->header('CF-Postal-Code'),
            'timezone' => $request?->header('CF-Timezone'),
            'latitude' => is_numeric($latitude) ? (float) $latitude : null,
            'longitude' => is_numeric($longitude) ? (float) $longitude : null,
        ]);
    }
}
