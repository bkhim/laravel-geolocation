<?php

use Bkhim\Geolocation\Providers\Cloudflare;
use Bkhim\Geolocation\Providers\NullDriver;
use Illuminate\Http\Request;

it('returns only the ip with the null driver', function () {
    $details = (new NullDriver)->lookup('8.8.8.8');

    expect($details->getIp())->toBe('8.8.8.8')
        ->and($details->getCountryCode())->toBeNull();
});

it('reads cloudflare visitor location headers', function () {
    app()->instance('request', Request::create('/login', 'GET', [], [], [], [
        'REMOTE_ADDR' => '1.2.3.4',
        'HTTP_CF_IPCOUNTRY' => 'BE',
        'HTTP_CF_IPCITY' => 'Antwerp',
        'HTTP_CF_REGION' => 'Antwerp',
        'HTTP_CF_IPLATITUDE' => '51.2194',
        'HTTP_CF_IPLONGITUDE' => '4.4025',
        'HTTP_CF_IPCONTINENT' => 'EU',
        'HTTP_CF_POSTAL_CODE' => '2000',
    ]));

    $details = (new Cloudflare)->lookup('1.2.3.4');

    expect($details->getIp())->toBe('1.2.3.4')
        ->and($details->getCountryCode())->toBe('BE')
        ->and($details->getCity())->toBe('Antwerp')
        ->and($details->getLatitude())->toBe(51.2194)
        ->and($details->getLongitude())->toBe(4.4025)
        ->and($details->getContinentCode())->toBe('EU')
        ->and($details->getPostalCode())->toBe('2000');
});

it('resolves cloudflare and null through the manager', function () {
    app()->instance('request', Request::create('/login', 'GET', [], [], [], [
        'REMOTE_ADDR' => '1.2.3.4',
        'HTTP_CF_IPCOUNTRY' => 'NL',
    ]));

    expect(app('geolocation')->driver('cloudflare')->lookup('1.2.3.4')->getCountryCode())->toBe('NL')
        ->and(app('geolocation')->driver('null')->lookup('1.2.3.4')->getIp())->toBe('1.2.3.4');
});
