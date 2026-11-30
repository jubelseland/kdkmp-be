<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/_test/trusted-proxy', fn (Request $request): array => [
        'secure' => $request->isSecure(),
        'ip' => $request->ip(),
    ]);
});

/**
 * @return array{secure: bool, ip: string}
 */
function requestThroughProxy(string $remoteAddress): array
{
    return test()
        ->withServerVariables(['REMOTE_ADDR' => $remoteAddress])
        ->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-For' => '198.51.100.20',
        ])
        ->getJson('/_test/trusted-proxy')
        ->assertSuccessful()
        ->json();
}

test('default config trusts any calling proxy', function () {
    config(['trustedproxy.proxies' => '*']);

    expect(requestThroughProxy('203.0.113.5'))
        ->toBe(['secure' => true, 'ip' => '198.51.100.20']);
});

test('private docker range proxy is trusted when configured', function () {
    config(['trustedproxy.proxies' => '172.16.0.0/12']);

    expect(requestThroughProxy('172.16.9.10'))
        ->toBe(['secure' => true, 'ip' => '198.51.100.20']);
});

test('forwarded headers from public addresses are ignored when restricted', function () {
    config(['trustedproxy.proxies' => '172.16.0.0/12']);

    expect(requestThroughProxy('203.0.113.5'))
        ->toBe(['secure' => false, 'ip' => '203.0.113.5']);
});

test('comma separated proxy list is supported', function (string $remoteAddress, bool $trusted) {
    config(['trustedproxy.proxies' => '10.0.0.0/8, 172.16.0.0/12']);

    expect(requestThroughProxy($remoteAddress)['secure'])->toBe($trusted);
})->with([
    'swarm overlay' => ['10.0.4.2', true],
    'docker bridge' => ['172.20.0.3', true],
    'public address' => ['192.0.2.1', false],
]);
