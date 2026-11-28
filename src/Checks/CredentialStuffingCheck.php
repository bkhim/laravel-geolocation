<?php

namespace Bkhim\Geolocation\Checks;

use Bkhim\Geolocation\Contracts\SecurityCheck;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Security\AttemptHistory;
use Bkhim\Geolocation\Security\CheckResult;

class CredentialStuffingCheck implements SecurityCheck
{
    public function __construct(protected AttemptHistory $history) {}

    public function check(LoginAttempt $attempt, array $options = []): ?CheckResult
    {
        $maxAccounts = (int) ($options['max_accounts'] ?? 5);
        $window = (int) ($options['window_minutes'] ?? 15);

        $accounts = $this->history->distinctIdentifiersFromIp($attempt, $window);

        if ($accounts < $maxAccounts) {
            return null;
        }

        return CheckResult::make(
            "This IP failed logins for {$accounts} accounts in the last {$window} minutes",
            context: ['accounts' => $accounts, 'window_minutes' => $window]
        );
    }
}
