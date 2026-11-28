<?php

use Bkhim\Geolocation\Fingerprinters\CookieFingerprinter;
use Bkhim\Geolocation\Fingerprinters\UserAgentFingerprinter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

function fingerprintRequest(string $userAgent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15'): Request
{
    return Request::create('/login', 'GET', [], [], [], ['HTTP_USER_AGENT' => $userAgent]);
}

it('normalises user-agent versions before hashing', function () {
    $fingerprinter = new UserAgentFingerprinter;

    $a = $fingerprinter->fingerprint(fingerprintRequest('Mozilla/5.0 Chrome/120.0.6099.109 Safari/537.36'));
    $b = $fingerprinter->fingerprint(fingerprintRequest('Mozilla/5.0 Chrome/121.0.6167.85 Safari/537.36'));
    $c = $fingerprinter->fingerprint(fingerprintRequest('Mozilla/5.0 Firefox/121.0'));

    expect($a)->toBe($b)
        ->and($a)->not->toBe($c)
        ->and($a)->toHaveLength(64);
});

it('returns a stable cookie fingerprint when the cookie exists', function () {
    $fingerprinter = new CookieFingerprinter;
    $request = Request::create('/login', 'GET', [], ['geolocation_device' => 'abc123']);

    $first = $fingerprinter->fingerprint($request);
    $second = $fingerprinter->fingerprint($request);

    expect($first)->toBe($second)
        ->and($first)->toBe(hash('sha256', 'abc123'));
});

it('creates and queues a device cookie when missing', function () {
    $fingerprinter = new CookieFingerprinter;
    $request = Request::create('/login', 'GET');

    $fingerprint = $fingerprinter->fingerprint($request);

    expect($fingerprint)->toHaveLength(64)
        ->and(Cookie::queued('geolocation_device'))->not->toBeNull();
});

it('supports a custom cookie name', function () {
    $fingerprinter = new CookieFingerprinter('my_device');
    $request = Request::create('/login', 'GET', [], ['my_device' => 'xyz']);

    expect($fingerprinter->fingerprint($request))->toBe(hash('sha256', 'xyz'));
});
