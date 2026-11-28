<?php

namespace Bkhim\Geolocation\Actions;

use Bkhim\Geolocation\Contracts\AuditLoggerInterface;
use Bkhim\Geolocation\Contracts\SecurityAction;
use Bkhim\Geolocation\Models\LoginAttempt;

/**
 * Writes a suspicious login to the audit log.
 */
class LogAction implements SecurityAction
{
    public function handle(LoginAttempt $attempt): void
    {
        try {
            app(AuditLoggerInterface::class)->log('Suspicious login', [
                'ip' => $attempt->ip,
                'user_id' => $attempt->authenticatable_id,
                'guard' => $attempt->guard,
                'risk_score' => $attempt->risk_score,
                'risk_level' => $attempt->risk_level,
                'reasons' => $attempt->reasonMessages(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
