<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourierWithdrawal extends Model
{
    use SoftDeletes;

    protected $fillable = [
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
        'bank_reference_number',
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
            if (!$withdrawal->withdrawal_number) {
                $withdrawal->withdrawal_number = $withdrawal->generateWithdrawalNumber();
            }
        });
    }

    /**
     * Generate unique withdrawal number
     */
    public function generateWithdrawalNumber(): string
    {
        $date = now()->format('Ymd');
        $lastWithdrawal = static::whereDate('created_at', now())
            ->orderBy('id', 'desc')
            ->first();

        $sequence = $lastWithdrawal ? (int) substr($lastWithdrawal->withdrawal_number, -4) + 1 : 1;

        return 'CWD-' . $date . '-' . str_pad($sequence, 4, '0', STR_PAD_LEFT);
    }
}
