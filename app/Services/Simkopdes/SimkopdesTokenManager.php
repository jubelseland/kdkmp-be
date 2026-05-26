<?php

namespace App\Services\Simkopdes;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class SimkopdesTokenManager
{
    public function getToken(): string
    {
        return Cache::remember(
            (string) config('simkopdes.auth.token_cache_key'),
            now()->addSeconds((int) config('simkopdes.auth.token_ttl_seconds')),
            fn () => $this->fetchNewToken(),
        );
    }

    public function refreshToken(): string
    {
        Cache::forget((string) config('simkopdes.auth.token_cache_key'));

        return $this->getToken();
    }

    private function fetchNewToken(): string
    {
        $cin = (string) config('simkopdes.customer_identification_number');
        if ($cin === '') {
            throw new RuntimeException('SIMKOPDES_CIN is not configured.');
        }

        $baseUrl = (string) config('simkopdes.base_url');
        $endpoint = (string) config('simkopdes.endpoints.technology_provider_member_auth');

        $timeout = (int) config('simkopdes.http.timeout_seconds');
        $connectTimeout = (int) config('simkopdes.http.connect_timeout_seconds');

        $response = Http::baseUrl($baseUrl)
            ->timeout($timeout)
            ->connectTimeout($connectTimeout)
            ->asJson()
            ->acceptJson()
            ->post($endpoint, [
                'customer_identification_number' => $cin,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException("Simkopdes auth failed: {$response->status()} {$response->body()}");
        }

        $token = (string) ($response->json('token') ?? '');
        if ($token === '') {
            throw new RuntimeException('Simkopdes auth response missing token.');
        }

        return $token;
    }
}
