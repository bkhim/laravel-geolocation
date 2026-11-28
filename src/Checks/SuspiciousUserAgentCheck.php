<?php

namespace Bkhim\Geolocation\Checks;

use Bkhim\Geolocation\Contracts\SecurityCheck;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Security\CheckResult;

class SuspiciousUserAgentCheck implements SecurityCheck
{
    /**
     * User agents that are almost never a person logging in.
     */
    protected const PATTERN = '/curl|wget|python-requests|python-urllib|go-http-client|java\/|okhttp|libwww-perl|headlesschrome|phantomjs|selenium|puppeteer|playwright|scrapy|httpclient|postmanruntime/i';

    public function check(LoginAttempt $attempt, array $options = []): ?CheckResult
    {
        $userAgent = trim((string) $attempt->user_agent);

        if ($userAgent === '') {
            return CheckResult::make('Login without a user agent');
        }

        if (preg_match(self::PATTERN, $userAgent) === 1) {
            return CheckResult::make('Login from a script or headless browser');
        }

        return null;
    }
}
