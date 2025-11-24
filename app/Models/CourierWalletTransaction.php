<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourierWalletTransaction extends Model
{
    protected $fillable = [
        'courier_id',
        'courier_wallet_id',
        'type',
        'amount',
        'balance_before',
        'balance_after',
        'reference_type',
        'reference_id',
        'description',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance_before' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the courier that owns this transaction.
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    /**
     * Get the wallet that owns this transaction.
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(CourierWallet::class, 'courier_wallet_id');
    }

    /**
     * Get the order if reference_type is 'order'.
     */
    public function order()
    {
        if ($this->reference_type === 'order' && $this->reference_id) {
            return Order::find($this->reference_id);
        }
        return null;
    }

    /**
     * Get the withdrawal if reference_type is 'withdrawal'.
     */
    public function withdrawal()
    {
        if ($this->reference_type === 'withdrawal' && $this->reference_id) {
            return CourierWithdrawal::find($this->reference_id);
        }
        return null;
    }
}
