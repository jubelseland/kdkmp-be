<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Buku hak penitip: satu baris per kejadian yang menambah atau mengurangi uang yang harus dibayar koperasi.
 * Angkanya tidak pernah diubah; yang berubah hanya penanda sudah dihitung (count_id) dan sudah dibayar
 * (settlement_id). Pembatalan ditulis sebagai baris baru.
 */
class ConsignmentEntry extends Model
{
    public const KIND_SALE = 'sale';

    public const KIND_REVERSAL = 'reversal';

    public const KIND_COMPENSATION = 'compensation';

    public const KIND_SURPLUS = 'surplus';

    private const MUTABLE = ['count_id', 'settlement_id', 'updated_at'];

    protected $fillable = [
        'cooperative_id',
        'member_id',
        'product_id',
        'kind',
        'quantity',
        'gross_amount',
        'amount',
        'cooperative_share',
        'consignment_receipt_item_id',
        'pos_transaction_id',
        'pos_transaction_detail_id',
        'reversal_of_id',
        'count_id',
        'settlement_id',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'gross_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'cooperative_share' => 'decimal:2',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $entry): void {
            if (array_diff(array_keys($entry->getDirty()), self::MUTABLE) !== []) {
                throw new LogicException('Hak penitip yang sudah tercatat tidak bisa diubah; tulis baris koreksi.');
            }
        });
        static::deleting(fn () => throw new LogicException('Hak penitip yang sudah tercatat tidak bisa dihapus; tulis baris koreksi.'));
    }

    /** @return array<string, string> */
    public static function kindLabels(): array
    {
        return [
            self::KIND_SALE => 'Terjual',
            self::KIND_REVERSAL => 'Dikembalikan pembeli',
            self::KIND_COMPENSATION => 'Ganti rugi',
            self::KIND_SURPLUS => 'Kelebihan di rak',
        ];
    }

    /** Belum dibayar, baik yang sudah maupun yang belum dihitung. */
    public function scopeUnpaid(Builder $query): Builder
    {
        return $query->whereNull('settlement_id');
    }

    /** Boleh dibayar: barangnya sudah dihitung dan haknya belum dibayar. */
    public function scopePayable(Builder $query): Builder
    {
        return $query->whereNull('settlement_id')->whereNotNull('count_id');
    }

    public function scopeUncounted(Builder $query): Builder
    {
        return $query->whereNull('count_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class)->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function receiptItem(): BelongsTo
    {
        return $this->belongsTo(ConsignmentReceiptItem::class, 'consignment_receipt_item_id');
    }

    public function posTransaction(): BelongsTo
    {
        return $this->belongsTo(PosTransaction::class)->withTrashed();
    }

    /** Baris yang membatalkan catatan penjualan ini. */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    public function consignmentCount(): BelongsTo
    {
        return $this->belongsTo(ConsignmentCount::class, 'count_id');
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(ConsignmentSettlement::class, 'settlement_id');
    }
}
