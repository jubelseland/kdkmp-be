<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Persetujuan tertulis anggota untuk melunasi belanja kredit dengan memotong Simpanan Sukarela (keputusan A8).
 * Berkas fisik disimpan koperasi; di sini dicatat nomor/keterangannya. Persetujuan dicabut, bukan dihapus.
 */
class MemberCreditConsent extends Model
{
    protected $fillable = [
        'cooperative_id',
        'member_id',
        'reference',
        'consent_date',
        'notes',
        'recorded_by',
        'revoked_at',
        'revoked_by',
        'revoke_reason',
    ];

    protected function casts(): array
    {
        return [
            'consent_date' => 'date',
            'revoked_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
