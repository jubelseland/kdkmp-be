<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ShuPeriod extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'period_year',
        'period_start_date',
        'period_end_date',
        'rat_date',
        'total_revenue',
        'total_cogs',
        'total_expense',
        'shu_before_tax',
        'tax_amount',
        'prior_loss_offset',
        'shu_amount',
        'status',
        'calculated_at',
        'calculated_by',
        'notes',
        'distribution_rules',
    ];

    protected $casts = [
        'period_start_date' => 'date',
        'period_end_date' => 'date',
        'rat_date' => 'date',
        'distribution_rules' => 'array',
        'total_revenue' => 'decimal:2',
        'total_cogs' => 'decimal:2',
        'total_expense' => 'decimal:2',
        'shu_before_tax' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'prior_loss_offset' => 'decimal:2',
        'shu_amount' => 'decimal:2',
        'calculated_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns this period.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the user who calculated this period.
     */
    public function calculatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calculated_by');
    }

    /**
     * Get all distributions for this period.
     */
    public function distributions(): HasMany
    {
        return $this->hasMany(ShuDistribution::class);
    }

    /**
     * Get allocation breakdown for this period.
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(ShuPeriodAllocation::class);
    }

    /**
     * Scope a query to only include periods with specific status.
     */
    public function scopeStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope a query to only include periods for a specific year.
     */
    public function scopeYear($query, int $year)
    {
        return $query->where('period_year', $year);
    }

    /**
     * Check if period can be calculated.
     */
    public function canBeCalculated(): bool
    {
        return $this->status === 'draft';
    }

    /**
     * Check if period can be distributed.
     */
    public function canBeDistributed(): bool
    {
        return $this->status === 'calculated';
    }

    /**
     * Check if period can be closed.
     */
    public function canBeClosed(): bool
    {
        return $this->status === 'distributed';
    }

    /**
     * Get formatted period label.
     */
    public function getPeriodLabelAttribute(): string
    {
        return "SHU Tahun {$this->period_year}";
    }
}
