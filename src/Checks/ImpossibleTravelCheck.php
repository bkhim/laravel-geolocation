<?php

namespace Bkhim\Geolocation\Checks;

use Bkhim\Geolocation\Contracts\SecurityCheck;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Security\AttemptHistory;
use Bkhim\Geolocation\Security\CheckResult;

class ImpossibleTravelCheck implements SecurityCheck
{
    public function __construct(protected AttemptHistory $history) {}

    public function check(LoginAttempt $attempt, array $options = []): ?CheckResult
    {
        if ($attempt->latitude === null || $attempt->longitude === null) {
            return null;
        }

        $previous = $this->history->lastWithCoordinates($attempt);

        if (! $previous) {
            return null;
        }

        $maxSpeed = (float) ($options['max_speed'] ?? 1000);

        $distance = $this->distance(
            (float) $previous->latitude,
            (float) $previous->longitude,
            (float) $attempt->latitude,
            (float) $attempt->longitude
        );

        $hours = max(
            1 / 60,
            $previous->created_at->diffInSeconds($attempt->created_at ?? now()) / 3600
        );

        $speed = $distance / $hours;

        if ($speed <= $maxSpeed) {
            return null;
        }

        return CheckResult::make(
            'Impossible travel: '.round($distance).' km in '.round($hours * 60).' minutes',
            context: [
                'distance_km' => round($distance, 2),
                'speed_kmh' => round($speed, 2),
            ]
        );
    }

    protected function distance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return $earthRadius * (2 * atan2(sqrt($a), sqrt(1 - $a)));
    }
}
