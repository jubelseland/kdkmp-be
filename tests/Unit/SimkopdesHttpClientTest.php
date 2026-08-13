<?php

use App\Services\Simkopdes\SimkopdesCrypto;
use App\Services\Simkopdes\SimkopdesHttpClient;
use App\Services\Simkopdes\SimkopdesTokenManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

it('refreshes bearer token on 401 and retries', function () {
    config()->set('simkopdes.enabled', true);
    config()->set('simkopdes.base_url', 'https://dev.api.merahputih.kop.id');
    config()->set('simkopdes.customer_identification_number', 'CIN123');
    config()->set('simkopdes.secret_key', '1a2b3c4d5e6f7g8h9i0j1k2l3m4n5o6p');
    config()->set('simkopdes.secret_key_iv', '1234567890abcdef');
    config()->set('simkopdes.http.retry_delays_ms', [0]); // fast retry for test
    config()->set('simkopdes.auth.token_cache_key', 'test:simkopdes:token');
    config()->set('simkopdes.endpoints.technology_provider_member_auth', '/api/technology-provider-member/auth');

    Cache::forget(config('simkopdes.auth.token_cache_key'));

    Http::fake([
        // token fetch
        'dev.api.merahputih.kop.id/api/technology-provider-member/auth' => Http::sequence()
            ->push(['message' => 'Success', 'token' => 'token-1'], 200)
            ->push(['message' => 'Success', 'token' => 'token-2'], 200),
        // first call fails with 401 then succeeds
        'dev.api.merahputih.kop.id/api/some-endpoint' => Http::sequence()
            ->push(['message' => 'Unauthorized'], 401)
            ->push(['message' => 'OK'], 200),
    ]);

    $tokenManager = app(SimkopdesTokenManager::class);
    $client = new SimkopdesHttpClient($tokenManager);

    $crypto = SimkopdesCrypto::fromConfig();

    $result = $client->send('POST', '/api/some-endpoint', ['x' => 1], $crypto);

    expect($result['status'])->toBe(200);
    expect($result['json']['message'])->toBe('OK');

    Http::assertSentCount(4); // auth + refresh auth + 2 endpoint attempts
});
