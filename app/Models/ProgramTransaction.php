<?php

namespace App\Models;

use App\Traits\TracksGatewayCancellation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProgramTransaction extends Model
{
    use SoftDeletes, TracksGatewayCancellation;

    protected $fillable = [
        'cooperative_id',
        'program_account_id',
        'program_obligation_id',
        'reference_number',
        'transaction_type',
        'amount',
        'balance_before',
        'balance_after',
        'payment_method_id',
        'transfer_proof',
        'confirmation_status',
        'rejection_reason',
        'description',
        'transaction_date',
        'processed_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance_before' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'transaction_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the transaction.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the program account that owns the transaction.
     */
    public function programAccount(): BelongsTo
    {
        return $this->belongsTo(ProgramAccount::class);
    }

    /**
     * Get the program obligation that owns the transaction.
     */
    public function programObligation(): BelongsTo
    {
        return $this->belongsTo(ProgramObligation::class);
    }

    /**
     * Get the user that processed the transaction.
     */
    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * Get the payment method that owns the transaction.
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * Check if transaction is pending
     */
    public function isPending(): bool
    {
        return $this->confirmation_status === 'pending';
    }

    /**
     * Check if transaction is confirmed
     */
    public function isConfirmed(): bool
    {
        return $this->confirmation_status === 'confirmed';
    }

    /**
     * Check if transaction is rejected
     */
    public function isRejected(): bool
    {
        return $this->confirmation_status === 'rejected';
    }
}
