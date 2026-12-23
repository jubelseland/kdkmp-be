<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bahan RAT yang dibekukan saat rapat diumumkan (laporan keuangan dan perhitungan SHU).
 * Tidak dapat diubah atau dihapus agar yang dibaca anggota sama dengan yang disahkan.
 */
class RatMeetingMaterial extends Model
{
    public const BALANCE_SHEET = 'balance_sheet';

    public const INCOME_STATEMENT = 'income_statement';

    public const EQUITY_STATEMENT = 'equity_statement';

    public const CASH_FLOW = 'cash_flow';

    public const SHU_CALCULATION = 'shu_calculation';

    protected $fillable = [
        'rat_meeting_id',
        'material_type',
        'title',
        'payload',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'captured_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Bahan RAT yang sudah dibekukan tidak dapat diubah.');
        });

        static::deleting(function (RatMeetingMaterial $material): void {
            if ($material->meeting && ! $material->meeting->isDraft()) {
                throw new \LogicException('Bahan RAT yang sudah dibekukan tidak dapat dihapus.');
            }
        });
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(RatMeeting::class, 'rat_meeting_id');
    }
}
