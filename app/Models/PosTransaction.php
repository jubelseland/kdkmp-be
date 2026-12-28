<?php

namespace App\Models;

use App\Helpers\NumberGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class PosTransaction extends Model
{
    use SoftDeletes {
        restore as private restoreRow;
    }

    protected $fillable = [
        'transaction_number',
        'store_id',
        'cooperative_id',
        'cashier_id',
        'pos_shift_id',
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
        'refunded_at' => 'datetime',
        'offline_created_at' => 'datetime',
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
     * Shift kasir tempat transaksi ini dibuat (null untuk transaksi sebelum fitur shift).
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(PosShift::class, 'pos_shift_id');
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

    /** Tagihan piutang anggota bila transaksi ini belanja kredit. */
    public function receivable(): HasOne
    {
        return $this->hasOne(MemberReceivable::class);
    }

    /**
     * Stok, hak penitip, dan simpanan diurus observer. Bila salah satunya gagal, transaksinya batal dipulihkan;
     * tanpa ini pemulihan massal menyisakan transaksi aktif yang stoknya tidak pernah berkurang.
     */
    public function restore(): bool
    {
        return DB::transaction(fn (): bool => (bool) $this->restoreRow());
    }

    /** Sama seperti `restore()`: pembalikan stok dan penghapusannya berhasil atau batal bersama. */
    public function delete(): ?bool
    {
        return DB::transaction(fn (): ?bool => parent::delete());
    }

    /** Struk lama yang digantikan transaksi ini, setelah sebagian barangnya dikembalikan pembeli. */
    public function replacedTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_transaction_id')->withTrashed();
    }

    /** Struk pengganti berisi barang yang tidak dikembalikan. */
    public function replacement(): HasOne
    {
        return $this->hasOne(self::class, 'replaces_transaction_id');
    }

    /** Catatan hak penitip dari barang titipan di transaksi ini. */
    public function consignmentEntries(): HasMany
    {
        return $this->hasMany(ConsignmentEntry::class);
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
        return NumberGenerator::generatePosTransactionNumber($cooperativeId);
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
        return $query->whereOnDate('transaction_date', today());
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
        return 'Rp '.number_format($this->total_amount, 0, ',', '.');
    }

    /**
     * Get the subtotal formatted as currency.
     */
    public function getSubtotalFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->subtotal, 0, ',', '.');
    }

    /**
     * Get the change amount formatted as currency.
     */
    public function getChangeAmountFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->change_amount, 0, ',', '.');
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
        return ! is_null($this->member_id);
    }
}
