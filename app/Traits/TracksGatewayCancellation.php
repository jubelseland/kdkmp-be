<?php

namespace App\Traits;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Transaksi yang dibatalkan otomatis oleh payment gateway (VA kedaluwarsa/gagal dibuat).
 * Berbeda dengan pembatalan oleh admin/anggota yang tetap tampil di riwayat.
 */
trait TracksGatewayCancellation
{
    public function initializeTracksGatewayCancellation(): void
    {
        $this->mergeFillable(['gateway_cancelled_at']);
        $this->mergeCasts(['gateway_cancelled_at' => 'datetime']);
    }

    public function isGatewayCancelled(): bool
    {
        return $this->gateway_cancelled_at !== null;
    }

    /**
     * Riwayat anggota: sembunyikan pembatalan otomatis gateway, kecuali klien meminta status "cancelled".
     */
    public function scopeVisibleToMember(Builder $query, ?string $requestedStatus = null): Builder
    {
        return $requestedStatus === 'cancelled' ? $query : $query->whereNull('gateway_cancelled_at');
    }

    public function scopeGatewayCancelledBefore(Builder $query, CarbonInterface $cutoff): Builder
    {
        return $query->whereNotNull('gateway_cancelled_at')->where('gateway_cancelled_at', '<=', $cutoff);
    }
}
