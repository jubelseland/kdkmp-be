<?php

namespace App\Services\CooperativeReset;

use Illuminate\Support\Facades\Cache;

/**
 * Penanda bahwa koperasi ditutup sementara selama reset. Kedaluwarsa sendiri jika job hilang.
 */
class CooperativeResetClosure
{
    private const TTL_SECONDS = 1800;

    public const MESSAGE = 'Data koperasi sedang direset. Silakan coba lagi beberapa menit lagi.';

    public function close(int $cooperativeId): void
    {
        Cache::put($this->key($cooperativeId), true, self::TTL_SECONDS);
    }

    public function open(int $cooperativeId): void
    {
        Cache::forget($this->key($cooperativeId));
    }

    public function isClosed(int $cooperativeId): bool
    {
        return Cache::has($this->key($cooperativeId));
    }

    private function key(int $cooperativeId): string
    {
        return "cooperative-reset:closed:{$cooperativeId}";
    }
}
