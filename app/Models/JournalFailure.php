<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jurnal otomatis yang belum berhasil dibuat; dicoba ulang oleh JournalFailureService sampai selesai. */
class JournalFailure extends Model
{
    public const KIND_POS_SALE = 'pos_sale';

    public const KIND_ORDER_SALE = 'order_sale';

    public const KIND_CREDIT_PAYMENT = 'credit_payment';

    public const KIND_CREDIT_PAYMENT_REVERSAL = 'credit_payment_reversal';

    public const KIND_CREDIT_WRITE_OFF = 'credit_write_off';

    public const KIND_CONSIGNMENT_COUNT = 'consignment_count';

    public const KIND_CONSIGNMENT_SETTLEMENT = 'consignment_settlement';

    public const KIND_CONSIGNMENT_SETTLEMENT_REVERSAL = 'consignment_settlement_reversal';

    protected $fillable = [
        'cooperative_id',
        'kind',
        'source_type',
        'source_id',
        'source_label',
        'reason',
        'attempts',
        'last_attempted_at',
        'resolved_at',
        'resolution_note',
    ];

    protected function casts(): array
    {
        return [
            'last_attempted_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /** @return array<string, string> */
    public static function kindLabels(): array
    {
        return [
            self::KIND_POS_SALE => 'Penjualan kasir',
            self::KIND_ORDER_SALE => 'Pesanan online',
            self::KIND_CREDIT_PAYMENT => 'Pelunasan kredit anggota',
            self::KIND_CREDIT_PAYMENT_REVERSAL => 'Pembatalan pelunasan kredit',
            self::KIND_CREDIT_WRITE_OFF => 'Hapus buku piutang',
            self::KIND_CONSIGNMENT_COUNT => 'Hitung sisa titipan',
            self::KIND_CONSIGNMENT_SETTLEMENT => 'Pembayaran penitip',
            self::KIND_CONSIGNMENT_SETTLEMENT_REVERSAL => 'Pembatalan pembayaran penitip',
        ];
    }

    public function scopeUnresolved(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    public function isResolved(): bool
    {
        return $this->resolved_at !== null;
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }
}
