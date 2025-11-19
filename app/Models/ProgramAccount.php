<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProgramAccount extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'member_id',
        'program_package_id',
        'program_package_variant_id',
        'account_number',
        'target_amount',
        'tenor_months',
        'monthly_deposit',
        'start_date',
        'end_date',
        'balance',
        'status',
        'booking_number',
        'booking_date',
        'booking_notes',
    ];

    protected $casts = [
        'target_amount' => 'decimal:2',
        'tenor_months' => 'integer',
        'monthly_deposit' => 'decimal:2',
        'start_date' => 'date',
        'end_date' => 'date',
        'balance' => 'decimal:2',
        'booking_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the program account.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the member that owns the program account.
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the program package that owns the program account.
     */
    public function programPackage(): BelongsTo
    {
        return $this->belongsTo(ProgramPackage::class);
    }

    /**
     * Get the program package variant that owns the program account.
     */
    public function programPackageVariant(): BelongsTo
    {
        return $this->belongsTo(ProgramPackageVariant::class);
    }

    /**
     * Get the program obligations for the program account.
     */
    public function programObligations(): HasMany
    {
        return $this->hasMany(ProgramObligation::class);
    }

    /**
     * Get the program transactions for the program account.
     */
    public function programTransactions(): HasMany
    {
        return $this->hasMany(ProgramTransaction::class);
    }

    /**
     * Calculate progress percentage
     */
    public function getProgressPercentageAttribute(): float
    {
        if ($this->target_amount <= 0) {
            return 0;
        }

        return min(100, ($this->balance / $this->target_amount) * 100);
    }

    /**
     * Get remaining amount to reach target
     */
    public function getRemainingAmountAttribute(): float
    {
        return max(0, $this->target_amount - $this->balance);
    }

    /**
     * Get paid obligations count
     */
    public function getPaidObligationsCountAttribute(): int
    {
        return $this->programObligations()->where('status', 'paid')->count();
    }

    /**
     * Get total obligations count
     */
    public function getTotalObligationsCountAttribute(): int
    {
        return $this->programObligations()->count();
    }

    /**
     * Check if all obligations are paid
     */
    public function isAllObligationsPaid(): bool
    {
        $totalObligations = $this->programObligations()->count();
        $paidObligations = $this->programObligations()->where('status', 'paid')->count();

        return $totalObligations > 0 && $totalObligations === $paidObligations;
    }
}
