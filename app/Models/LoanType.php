<?php

namespace App\Models;

use App\Support\LoanScheduleCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LoanType extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'name',
        'code',
        'min_amount',
        'max_amount',
        'min_term_months',
        'max_term_months',
        'max_savings_multiplier',
        'interest_rate',
        'admin_fee',
        'admin_fee_type',
        'provision_fee_value',
        'provision_fee_type',
        'other_fee_value',
        'other_fee_type',
        'penalty_rate',
        'required_documents',
        'description',
        'is_active',
    ];

    protected $casts = [
        'min_amount' => 'decimal:2',
        'max_amount' => 'decimal:2',
        'min_term_months' => 'integer',
        'max_term_months' => 'integer',
        'max_savings_multiplier' => 'decimal:2',
        'interest_rate' => 'decimal:4',
        'admin_fee' => 'decimal:2',
        'provision_fee_value' => 'decimal:2',
        'other_fee_value' => 'decimal:2',
        'penalty_rate' => 'decimal:4',
        'required_documents' => 'array',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the loan type.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the loans for the loan type.
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /**
     * Jenis pinjaman yang pernah dipakai pinjaman (termasuk yang sudah dihapus) tidak boleh dihapus;
     * cukup dinonaktifkan agar riwayat pinjaman tetap utuh.
     */
    public function isDeletionLocked(): bool
    {
        return $this->loans()->withTrashed()->exists();
    }

    /**
     * Scope a query to only include active loan types.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Get the interest rate as percentage.
     */
    public function getInterestRatePercentageAttribute(): float
    {
        return $this->interest_rate * 100;
    }

    /**
     * Get the minimum amount formatted as currency.
     */
    public function getMinAmountFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->min_amount, 0, ',', '.');
    }

    /**
     * Get the maximum amount formatted as currency.
     */
    public function getMaxAmountFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->max_amount, 0, ',', '.');
    }

    /**
     * Get the admin fee formatted as currency.
     */
    public function getAdminFeeFormattedAttribute(): string
    {
        if ($this->admin_fee_type === 'percentage') {
            return rtrim(rtrim(number_format((float) $this->admin_fee, 2, ',', '.'), '0'), ',').'%';
        }

        return 'Rp '.number_format($this->admin_fee, 0, ',', '.');
    }

    /**
     * Nilai biaya administrasi dalam Rupiah untuk pokok tertentu (nominal tetap atau persen dari pokok).
     */
    public function adminFeeFor(float $principal): float
    {
        return round(LoanScheduleCalculator::feeAmount(
            $principal,
            (float) $this->admin_fee,
            (string) ($this->admin_fee_type ?? 'nominal'),
        ), 2);
    }

    /**
     * Get the penalty rate as percentage.
     */
    public function getPenaltyRatePercentageAttribute(): float
    {
        return $this->penalty_rate * 100;
    }
}
