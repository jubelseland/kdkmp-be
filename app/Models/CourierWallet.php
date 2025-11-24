<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class CourierWallet extends Model
{
    protected $fillable = [
        'courier_id',
        'cooperative_id',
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
     * Get the cooperative that owns the wallet.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the withdrawals for the wallet.
     */
    public function withdrawals(): HasMany
    {
        return $this->hasMany(CourierWithdrawal::class, 'courier_id', 'courier_id');
    }

    /**
     * Get the wallet transactions.
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(CourierWalletTransaction::class, 'courier_wallet_id');
    }

    /**
     * Add balance to wallet (credit) with transaction logging and race condition protection.
     *
     * @param float $amount
     * @param string|null $referenceType Tipe referensi (e.g., 'order', 'adjustment')
     * @param int|null $referenceId ID referensi (e.g., order_id)
     * @param string|null $description Deskripsi transaksi
     * @return CourierWalletTransaction|null
     */
    public function credit(
        float $amount,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $description = null
    ): ?CourierWalletTransaction {
        if ($amount <= 0) {
            return null;
        }

        return DB::transaction(function () use ($amount, $referenceType, $referenceId, $description) {
            // Lock wallet row untuk mencegah race condition
            $wallet = self::lockForUpdate()->find($this->id);

            if (!$wallet) {
                throw new \Exception("Wallet not found");
            }

            $balanceBefore = (float) $wallet->balance;
            $balanceAfter = $balanceBefore + $amount;

            // Update wallet balance
            $wallet->balance = $balanceAfter;
            $wallet->total_earned += $amount;
            $wallet->save();

            // Create transaction record
            $transaction = CourierWalletTransaction::create([
                'courier_id' => $wallet->courier_id,
                'courier_wallet_id' => $wallet->id,
                'type' => 'credit',
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => $description ?? 'Pendapatan ongkir',
            ]);

            // Refresh this instance
            $this->refresh();

            return $transaction;
        });
    }

    /**
     * Deduct balance from wallet (debit) with transaction logging and race condition protection.
     *
     * @param float $amount
     * @param string|null $referenceType Tipe referensi (e.g., 'withdrawal', 'adjustment')
     * @param int|null $referenceId ID referensi (e.g., withdrawal_id)
     * @param string|null $description Deskripsi transaksi
     * @return CourierWalletTransaction|null
     */
    public function debit(
        float $amount,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $description = null
    ): ?CourierWalletTransaction {
        if ($amount <= 0) {
            return null;
        }

        return DB::transaction(function () use ($amount, $referenceType, $referenceId, $description) {
            // Lock wallet row untuk mencegah race condition
            $wallet = self::lockForUpdate()->find($this->id);

            if (!$wallet) {
                throw new \Exception("Wallet not found");
            }

            // Check if balance is sufficient
            if ((float) $wallet->balance < $amount) {
                throw new \Exception("Insufficient balance. Current balance: {$wallet->balance}, Requested: {$amount}");
            }

            $balanceBefore = (float) $wallet->balance;
            $balanceAfter = $balanceBefore - $amount;

            // Update wallet balance
            $wallet->balance = $balanceAfter;
            $wallet->total_withdrawn += $amount;
            $wallet->save();

            // Create transaction record
            $transaction = CourierWalletTransaction::create([
                'courier_id' => $wallet->courier_id,
                'courier_wallet_id' => $wallet->id,
                'type' => 'debit',
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => $description ?? 'Penarikan dana',
            ]);

            // Refresh this instance
            $this->refresh();

            return $transaction;
        });
    }

    /**
     * Check if wallet has sufficient balance
     */
    public function hasSufficientBalance(float $amount): bool
    {
        return (float) $this->balance >= $amount;
    }

    /**
     * Get total amount of pending withdrawals (requested, approved)
     * This is used to calculate available balance
     *
     * @return float
     */
    public function getPendingWithdrawalsTotal(): float
    {
        return (float) $this->withdrawals()
            ->whereIn('status', ['requested', 'approved'])
            ->sum('amount');
    }

    /**
     * Get available balance (current balance minus pending withdrawals)
     * This is the balance that can be used for new withdrawal requests
     *
     * @return float
     */
    public function getAvailableBalance(): float
    {
        $currentBalance = (float) $this->balance;
        $pendingWithdrawals = $this->getPendingWithdrawalsTotal();

        return max(0, $currentBalance - $pendingWithdrawals);
    }

    /**
     * Check if wallet has sufficient available balance (considering pending withdrawals)
     *
     * @param float $amount
     * @return bool
     */
    public function hasSufficientAvailableBalance(float $amount): bool
    {
        return $this->getAvailableBalance() >= $amount;
    }

    /**
     * Check if a credit transaction already exists for a specific reference.
     * This helps prevent duplicate credits for the same order.
     *
     * @param string $referenceType
     * @param int $referenceId
     * @return bool
     */
    public function hasCreditForReference(string $referenceType, int $referenceId): bool
    {
        return $this->transactions()
            ->where('type', 'credit')
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->exists();
    }
}
