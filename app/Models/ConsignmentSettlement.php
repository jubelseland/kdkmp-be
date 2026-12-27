<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pembayaran hak penitip oleh bendahara. Tidak bisa dihapus: salah bayar dibatalkan dengan alasan, lalu haknya
 * kembali belum dibayar.
 */
class ConsignmentSettlement extends Model
{
    /** Tunai dari kas bendahara, bukan dari laci kasir. */
    public const METHOD_CASH = 'cash';

    public const METHOD_BANK_TRANSFER = 'bank_transfer';

    public const METHOD_SAVING_DEPOSIT = 'saving_deposit';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'cooperative_id',
        'member_id',
        'settlement_number',
        'sold_amount',
        'compensation_amount',
        'deduction_amount',
        'amount',
        'method',
        'reference',
        'representative_name',
        'notes',
        'status',
        'lines',
        'idempotency_key',
        'saving_transaction_id',
        'paid_at',
        'paid_by',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'sold_amount' => 'decimal:2',
            'compensation_amount' => 'decimal:2',
            'deduction_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'lines' => 'array',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return array<string, string> */
    public static function methodLabels(): array
    {
        return [
            self::METHOD_CASH => 'Tunai dari bendahara',
            self::METHOD_BANK_TRANSFER => 'Transfer bank',
            self::METHOD_SAVING_DEPOSIT => 'Masuk Simpanan Sukarela',
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_PAID => 'Dibayar',
            self::STATUS_CANCELLED => 'Dibatalkan',
        ];
    }

    public function methodLabel(): string
    {
        return self::methodLabels()[$this->method] ?? $this->method;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PAID);
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class)->withTrashed();
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ConsignmentEntry::class, 'settlement_id');
    }

    public function savingTransaction(): BelongsTo
    {
        return $this->belongsTo(SavingTransaction::class)->withTrashed();
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
