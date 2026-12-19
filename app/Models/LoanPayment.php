<?php

namespace App\Models;

use App\Traits\TracksGatewayCancellation;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class LoanPayment extends Model
{
    use HasFactory, SoftDeletes, TracksGatewayCancellation;

    /** Pembayaran yang sudah dikonfirmasi sudah masuk kas dan jurnal, jadi tidak boleh dihapus. */
    public function isDeletionLocked(): bool
    {
        return $this->status === 'confirmed';
    }

    protected $fillable = [
        'cooperative_id',
        'reference_number',
        'loan_id',
        'loan_schedule_id',
        'payment_method_id',
        'amount',
        'principal_payment',
        'interest_payment',
        'late_fee_payment',
        'transfer_proof',
        'payment_date',
        'status',
        'notes',
        'processed_by',
        'processed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'principal_payment' => 'decimal:2',
        'interest_payment' => 'decimal:2',
        'late_fee_payment' => 'decimal:2',
        'payment_date' => 'date',
        'processed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the payment.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the loan that owns the payment.
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /**
     * Get the loan schedule that owns the payment.
     */
    public function loanSchedule(): BelongsTo
    {
        return $this->belongsTo(LoanSchedule::class);
    }

    /**
     * Get the payment method for the payment.
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * Get the user who processed the payment.
     */
    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * Scope a query to only include pending payments.
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope a query to only include confirmed payments.
     */
    public function scopeConfirmed($query)
    {
        return $query->where('status', 'confirmed');
    }

    /**
     * Scope a query to only include rejected payments.
     */
    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    /**
     * Get the formatted amount.
     */
    public function getAmountFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->amount, 0, ',', '.');
    }

    /**
     * Get the formatted principal payment.
     */
    public function getPrincipalPaymentFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->principal_payment, 0, ',', '.');
    }

    /**
     * Get the formatted interest payment.
     */
    public function getInterestPaymentFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->interest_payment, 0, ',', '.');
    }

    /**
     * Get the formatted late fee payment.
     */
    public function getLateFeePaymentFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->late_fee_payment, 0, ',', '.');
    }

    /**
     * Check if the payment is confirmed.
     */
    public function isConfirmed(): bool
    {
        return $this->status === 'confirmed';
    }

    /**
     * Check if the payment is rejected.
     */
    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    /**
     * Check if the payment is pending.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
