<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LoanSchedule extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'loan_id',
        'installment_number',
        'due_date',
        'principal_amount',
        'interest_amount',
        'total_amount',
        'paid_amount',
        'remaining_amount',
        'status',
        'paid_date',
        'penalty_fee',
        'penalty_paid',
        'penalty_remaining',
    ];

    protected $casts = [
        'principal_amount' => 'decimal:2',
        'interest_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
        'penalty_fee' => 'decimal:2',
        'penalty_paid' => 'decimal:2',
        'penalty_remaining' => 'decimal:2',
        'due_date' => 'date',
        'paid_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the schedule.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the loan that owns the schedule.
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /**
     * Get the loan payments for the schedule.
     */
    public function loanPayments(): HasMany
    {
        return $this->hasMany(LoanPayment::class);
    }

    /**
     * Scope a query to only include pending schedules.
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope a query to only include paid schedules.
     */
    public function scopePaid($query)
    {
        return $query->where('status', 'paid');
    }

    /**
     * Scope a query to only include overdue schedules.
     */
    public function scopeOverdue($query)
    {
        return $query->where('status', 'overdue');
    }

    /**
     * Scope a query to only include partial schedules.
     */
    public function scopePartial($query)
    {
        return $query->where('status', 'partial');
    }

    /**
     * Scope a query to only include schedules due today or before.
     */
    public function scopeDueTodayOrBefore($query)
    {
        return $query->where('due_date', '<=', now()->toDateString());
    }

    /**
     * Get the formatted principal amount.
     */
    public function getPrincipalAmountFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->principal_amount, 0, ',', '.');
    }

    /**
     * Get the formatted interest amount.
     */
    public function getInterestAmountFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->interest_amount, 0, ',', '.');
    }

    /**
     * Get the formatted total amount.
     */
    public function getTotalAmountFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->total_amount, 0, ',', '.');
    }

    /**
     * Get the formatted paid amount.
     */
    public function getPaidAmountFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->paid_amount, 0, ',', '.');
    }

    /**
     * Get the formatted remaining amount.
     */
    public function getRemainingAmountFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->remaining_amount, 0, ',', '.');
    }

    /**
     * Get the formatted penalty fee.
     */
    public function getLateFeeFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->penalty_fee, 0, ',', '.');
    }

    /**
     * Total tagihan yang harus dibayar untuk melunasi angsuran ini (angsuran + sisa denda).
     */
    public function getAmountDueAttribute(): float
    {
        if ($this->status === 'paid') {
            return 0.0;
        }

        return (float) $this->total_amount + (float) $this->penalty_remaining;
    }

    /**
     * Check if the schedule is overdue.
     */
    public function isOverdue(): bool
    {
        return $this->due_date->format('Y-m-d') < now()->toDateString() && $this->status !== 'paid';
    }

    /**
     * Check if the schedule is fully paid.
     */
    public function isFullyPaid(): bool
    {
        return $this->paid_amount >= $this->total_amount;
    }

    /**
     * Check if the schedule is partially paid.
     */
    public function isPartiallyPaid(): bool
    {
        return $this->paid_amount > 0 && $this->paid_amount < $this->total_amount;
    }

    /**
     * Calculate penalty fee based on loan type penalty rate.
     */
    public function calculatePenaltyFee(): float
    {
        if ($this->status === 'paid' || $this->due_date->format('Y-m-d') >= now()->toDateString()) {
            return 0;
        }

        $penaltyRatePercentage = (float) ($this->loan?->loanType?->penalty_rate ?? 0);

        // Denda = (penalty_rate % per bulan) * total_angsuran * jumlah bulan keterlambatan (bulan berjalan dihitung penuh)
        return round((float) $this->total_amount * $penaltyRatePercentage / 100 * $this->monthsLate(), 2);
    }

    /**
     * Jumlah bulan keterlambatan; setiap 30 hari (atau bagiannya) dihitung satu bulan.
     */
    public function monthsLate(): int
    {
        $daysLate = $this->daysLate();

        return $daysLate > 0 ? (int) ceil($daysLate / 30) : 0;
    }

    /**
     * Jumlah hari keterlambatan sejak jatuh tempo (0 jika belum lewat).
     */
    public function daysLate(): int
    {
        $dueDate = $this->due_date->copy()->startOfDay();
        $today = now()->startOfDay();

        return $dueDate->lt($today) ? (int) $dueDate->diffInDays($today) : 0;
    }

    /**
     * Update penalty fee and remaining amount.
     */
    public function updatePenaltyFee(): void
    {
        $penalty = $this->calculatePenaltyFee();
        $this->update([
            'penalty_fee' => $penalty,
            'penalty_remaining' => $penalty - $this->penalty_paid,
        ]);
    }

    /**
     * Pay penalty amount.
     */
    public function payPenalty(float $amount): void
    {
        $this->penalty_paid += $amount;
        $this->penalty_remaining = $this->penalty_fee - $this->penalty_paid;
        $this->save();
    }
}
