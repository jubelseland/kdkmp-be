<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShuPeriodAllocation extends Model
{
    protected $fillable = [
        'shu_period_id',
        'shu_allocation_type_id',
        'allocation_name',
        'allocation_code',
        'allocation_type',
        'chart_of_account_id',
        'percentage',
        'amount',
        'is_active',
        'order',
    ];

    protected $casts = [
        'percentage' => 'decimal:2',
        'amount' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function shuPeriod(): BelongsTo
    {
        return $this->belongsTo(ShuPeriod::class);
    }

    public function allocationType(): BelongsTo
    {
        return $this->belongsTo(ShuAllocationType::class, 'shu_allocation_type_id');
    }

    public function chartOfAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class);
    }
}
