<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class PosTransaction extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'transaction_number',
        'store_id',
        'cooperative_id',
        'cashier_id',
        'member_id',
        'customer_name',
        'subtotal',
        'discount_percentage',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'payment_method_id',
        'cash_received',
        'change_amount',
        'notes',
        'transaction_date',
        'status',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'cash_received' => 'decimal:2',
        'change_amount' => 'decimal:2',
        'transaction_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the store that owns the transaction.
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Get the cooperative that owns the transaction.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the cashier (user) who processed the transaction.
     */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    /**
     * Get the member who made the transaction (nullable for walk-in customers).
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the payment method for the transaction.
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * Get the transaction details (items).
     */
    public function details(): HasMany
    {
        return $this->hasMany(PosTransactionDetail::class);
    }

    /**
     * Generate nomor transaksi unik secara atomic menggunakan MySQL advisory lock.
     *
     * Format: TRX{Ymd}{seq4} — mis. TRX202504080003
     * Advisory lock mencegah dua request mendapat seq yang sama bersamaan.
     * Unique constraint (cooperative_id, transaction_number) menjadi safety-net terakhir.
     *
     * @throws \RuntimeException jika gagal acquire lock dalam 10 detik
     */
    public static function generateTransactionNumber(int $cooperativeId): string
    {
        $today    = now()->toDateString();
        $lockName = "pos_txn_{$cooperativeId}_{$today}";

        // Acquire advisory lock (timeout 10 detik)
        $locked = DB::selectOne("SELECT GET_LOCK(?, 10) AS acquired", [$lockName]);

        if (! $locked || ! $locked->acquired) {
            throw new \RuntimeException('Gagal mengunci nomor transaksi. Coba lagi sebentar.');
        }

        try {
            $last = static::where('cooperative_id', $cooperativeId)
                ->whereDate('transaction_date', $today)
                ->orderByDesc('id')
                ->value('transaction_number');

            if ($last && preg_match('/(\d{4})$/', $last, $m)) {
                $nextSeq = (int) $m[1] + 1;
            } else {
                $nextSeq = 1;
            }

            return 'TRX' . now()->format('Ymd') . str_pad($nextSeq, 4, '0', STR_PAD_LEFT);
        } finally {
            DB::statement("SELECT RELEASE_LOCK(?)", [$lockName]);
        }
    }

    /**
     * Scope a query to only include completed transactions.
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    /**
     * Scope a query to only include cancelled transactions.
     */
    public function scopeCancelled($query)
    {
        return $query->where('status', 'cancelled');
    }

    /**
     * Scope a query to only include refunded transactions.
     */
    public function scopeRefunded($query)
    {
        return $query->where('status', 'refunded');
    }

    /**
     * Scope a query to transactions for today.
     */
    public function scopeToday($query)
    {
        return $query->whereDate('transaction_date', today());
    }

    /**
     * Scope a query to transactions for a specific date range.
     */
    public function scopeDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('transaction_date', [$startDate, $endDate]);
    }

    /**
     * Scope a query to transactions for a specific store.
     */
    public function scopeForStore($query, $storeId)
    {
        return $query->where('store_id', $storeId);
    }

    /**
     * Scope a query to transactions for a specific member.
     */
    public function scopeForMember($query, $memberId)
    {
        return $query->where('member_id', $memberId);
    }

    /**
     * Get the total profit for this transaction.
     */
    public function getTotalProfitAttribute(): float
    {
        return $this->details->sum('profit');
    }

    /**
     * Get the total amount formatted as currency.
     */
    public function getTotalAmountFormattedAttribute(): string
    {
        return 'Rp ' . number_format($this->total_amount, 0, ',', '.');
    }

    /**
     * Get the subtotal formatted as currency.
     */
    public function getSubtotalFormattedAttribute(): string
    {
        return 'Rp ' . number_format($this->subtotal, 0, ',', '.');
    }

    /**
     * Get the change amount formatted as currency.
     */
    public function getChangeAmountFormattedAttribute(): string
    {
        return 'Rp ' . number_format($this->change_amount, 0, ',', '.');
    }

    /**
     * Check if the transaction is completed.
     */
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * Check if the transaction is cancelled.
     */
    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /**
     * Check if the transaction is refunded.
     */
    public function isRefunded(): bool
    {
        return $this->status === 'refunded';
    }

    /**
     * Check if the transaction has a member.
     */
    public function hasMember(): bool
    {
        return !is_null($this->member_id);
    }
}
