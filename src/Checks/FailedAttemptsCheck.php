<?php

namespace Bkhim\Geolocation\Checks;

use Bkhim\Geolocation\Contracts\SecurityCheck;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Security\AttemptHistory;
use Bkhim\Geolocation\Security\CheckResult;

class FailedAttemptsCheck implements SecurityCheck
{
    public function __construct(protected AttemptHistory $history) {}

    public function check(LoginAttempt $attempt, array $options = []): ?CheckResult
    {
        $maxFailures = (int) ($options['max_failures'] ?? 5);
        $window = (int) ($options['window_minutes'] ?? 15);

        $failures = $this->history->failedAttemptsForUser($attempt, $window);

        if ($failures < $maxFailures) {
            return null;
        }

        return CheckResult::make(
            "{$failures} failed logins in the last {$window} minutes",
            context: ['failures' => $failures, 'window_minutes' => $window]
        );
    }
}
