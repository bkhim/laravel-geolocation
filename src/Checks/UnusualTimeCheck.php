<?php

namespace Bkhim\Geolocation\Checks;

use Bkhim\Geolocation\Contracts\SecurityCheck;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Security\AttemptHistory;
use Bkhim\Geolocation\Security\CheckResult;

class UnusualTimeCheck implements SecurityCheck
{
    public function __construct(protected AttemptHistory $history) {}

    public function check(LoginAttempt $attempt, array $options = []): ?CheckResult
    {
        $minHistory = (int) ($options['min_history'] ?? 5);
        $tolerance = (int) ($options['tolerance_hours'] ?? 1);

        if ($this->history->successfulCount($attempt) < $minHistory) {
            return null;
        }

        $hours = $this->history->successfulHours($attempt);
        $current = (int) ($attempt->created_at ?? now())->format('G');

        foreach ($hours as $hour) {
            $distance = min(
                abs($current - $hour),
                24 - abs($current - $hour)
            );

            if ($distance <= $tolerance) {
                return null;
            }
        }

        return CheckResult::make(
            'Login at an unusual time ('.str_pad((string) $current, 2, '0', STR_PAD_LEFT).':00)',
            context: ['hour' => $current, 'known_hours' => $hours]
        );
    }
}
