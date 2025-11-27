<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShuAllocationItem extends Model
{
    protected $fillable = [
        'shu_allocation_setting_id',
        'shu_allocation_type_id',
        'is_active',
        'percentage',
        'order',
        'description',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'percentage' => 'decimal:2',
        'order' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the allocation setting that owns this item.
     */
    public function setting(): BelongsTo
    {
        return $this->belongsTo(ShuAllocationSetting::class, 'shu_allocation_setting_id');
    }

    /**
     * Get the allocation type (master data) for this item.
     */
    public function allocationType(): BelongsTo
    {
        return $this->belongsTo(ShuAllocationType::class, 'shu_allocation_type_id');
    }

    /**
     * Scope a query to only include active items.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
