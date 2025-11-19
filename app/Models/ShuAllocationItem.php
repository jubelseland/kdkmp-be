<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShuAllocationItem extends Model
{
    protected $fillable = [
        'shu_allocation_setting_id',
        'name',
        'code',
        'percentage',
        'order',
        'description',
    ];

    protected $casts = [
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
}
