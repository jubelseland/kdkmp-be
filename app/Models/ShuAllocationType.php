<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShuAllocationType extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'allocation_type',
        'chart_of_account_id',
        'order',
    ];

    protected $casts = [
        'allocation_type' => 'string',
        'order' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the chart of account for this allocation type.
     */
    public function chartOfAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class);
    }

    /**
     * Get all allocation items that use this type.
     */
    public function allocationItems(): HasMany
    {
        return $this->hasMany(ShuAllocationItem::class);
    }

    /**
     * Scope a query to only include wajib (mandatory) types.
     */
    public function scopeWajib($query)
    {
        return $query->where('allocation_type', 'wajib');
    }

    /**
     * Scope a query to only include opsional (optional) types.
     */
    public function scopeOpsional($query)
    {
        return $query->where('allocation_type', 'opsional');
    }

    /**
     * Scope a query to only include active types (tidak di-soft delete).
     */
    public function scopeActive($query)
    {
        return $query->whereNull('deleted_at');
    }

    /**
     * Scope a query to only include default types (9 kategori fixed - order 1-9).
     */
    public function scopeDefault($query)
    {
        return $query->whereBetween('order', [1, 9]);
    }
}
