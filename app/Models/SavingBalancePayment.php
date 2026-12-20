<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Pembayaran belanja dengan saldo simpanan anggota; dibuat dan dikembalikan oleh SavingBalancePaymentService.
 */
class SavingBalancePayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'cooperative_id',
        'member_id',
        'payable_type',
        'payable_id',
        'saving_account_id',
        'payment_method_id',
        'saving_transaction_id',
        'refund_saving_transaction_id',
        'amount',
        'refunded_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'refunded_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * @return BelongsTo<SavingAccount, $this>
     */
    public function savingAccount(): BelongsTo
    {
        return $this->belongsTo(SavingAccount::class);
    }

    /**
     * @return BelongsTo<SavingTransaction, $this>
     */
    public function savingTransaction(): BelongsTo
    {
        return $this->belongsTo(SavingTransaction::class);
    }

    /**
     * @return BelongsTo<SavingTransaction, $this>
     */
    public function refundSavingTransaction(): BelongsTo
    {
        return $this->belongsTo(SavingTransaction::class, 'refund_saving_transaction_id');
    }

    public function isRefunded(): bool
    {
        return $this->refunded_at !== null;
    }
}
