<?php

namespace App\Models;

use App\Helpers\NumberGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CourierWithdrawal extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'courier_id',
        'courier_bank_id',
        'withdrawal_number',
        'amount',
        'notes',
        'status',
        'request_date',
        'approval_date',
        'approved_by',
        'approval_notes',
        'disbursement_date',
        'disbursed_by',
        'payment_method',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'request_date' => 'date',
        'approval_date' => 'date',
        'disbursement_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the withdrawal.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the courier that owns the withdrawal.
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    /**
     * Get the bank account used for this withdrawal.
     */
    public function courierBank(): BelongsTo
    {
        return $this->belongsTo(CourierBankAccount::class, 'courier_bank_id');
    }

    /**
     * Get the user that approved the withdrawal.
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get the user that disbursed the withdrawal.
     */
    public function disbursedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disbursed_by');
    }

    /**
     * Boot method untuk auto-generate withdrawal number
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($withdrawal) {
            // Auto-set cooperative_id from courier if not set
            if (empty($withdrawal->cooperative_id) && $withdrawal->courier_id) {
                $courier = Courier::find($withdrawal->courier_id);
                if ($courier && $courier->cooperative_id) {
                    $withdrawal->cooperative_id = $courier->cooperative_id;
                }
            }

            if (empty($withdrawal->withdrawal_number)) {
                $withdrawal->withdrawal_number = NumberGenerator::generateCourierWithdrawalNumber(
                    (int) $withdrawal->cooperative_id,
                );
            }
        });
    }
}
