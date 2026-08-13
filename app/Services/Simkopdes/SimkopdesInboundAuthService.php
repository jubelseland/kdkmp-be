<?php

namespace App\Services\Simkopdes;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

final class SimkopdesInboundAuthService
{
    public function authenticate(string $sourceIdentificationNumber): ?string
    {
        $expected = trim((string) config('simkopdes.source_identification_number'));
        if ($expected === '') {
            throw new RuntimeException('SIMKOPDES_SOURCE_IDENTIFICATION_NUMBER is not configured.');
        }

        if (! hash_equals($expected, trim($sourceIdentificationNumber))) {
            return null;
        }

        $token = Str::random(64);

        $cacheKey = $this->tokenCacheKey($token);
        $ttlSeconds = (int) config('simkopdes.inbound_auth.token_ttl_seconds', 55 * 60);

        Cache::put($cacheKey, true, now()->addSeconds($ttlSeconds));

        return $token;
    }

    public function tokenIsValid(string $token): bool
    {
        $token = trim($token);
        if ($token === '') {
            return false;
        }

        return Cache::has($this->tokenCacheKey($token));
    }

    private function tokenCacheKey(string $token): string
    {
        $prefix = (string) config('simkopdes.inbound_auth.token_cache_prefix', 'simkopdes:inbound:token');

        return $prefix.':'.hash('sha256', $token);
    }
}
