<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourierWallet extends Model
{
    protected $fillable = [
        'courier_id',
        'balance',
        'total_earned',
        'total_withdrawn',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'total_earned' => 'decimal:2',
        'total_withdrawn' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the courier that owns the wallet.
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    /**
     * Get the withdrawals for the wallet.
     */
    public function withdrawals(): HasMany
    {
        return $this->hasMany(CourierWithdrawal::class, 'courier_id', 'courier_id');
    }

    /**
     * Add balance to wallet (credit)
     */
    public function credit(float $amount): void
    {
        $this->balance += $amount;
        $this->total_earned += $amount;
        $this->save();
    }

    /**
     * Deduct balance from wallet (debit)
     */
    public function debit(float $amount): bool
    {
        if ($this->balance < $amount) {
            return false;
        }

        $this->balance -= $amount;
        $this->total_withdrawn += $amount;
        $this->save();

        return true;
    }

    /**
     * Check if wallet has sufficient balance
     */
    public function hasSufficientBalance(float $amount): bool
    {
        return $this->balance >= $amount;
    }
}
