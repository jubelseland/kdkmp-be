<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliverySetting extends Model
{
    public const AUTO_ASSIGN_MODE_ROUND_ROBIN = 'round_robin';

    protected $fillable = [
        'cooperative_id',
        'price_per_km',
        'minimum_distance_km',
        'minimum_fee',
        'weight_threshold_kg',
        'additional_fee',
        'courier_share_percentage',
        'auto_assign_enabled',
        'auto_assign_mode',
        'is_active',
    ];

    protected $casts = [
        'price_per_km' => 'decimal:2',
        'minimum_distance_km' => 'decimal:2',
        'minimum_fee' => 'decimal:2',
        'weight_threshold_kg' => 'decimal:2',
        'additional_fee' => 'decimal:2',
        'courier_share_percentage' => 'decimal:2',
        'auto_assign_enabled' => 'boolean',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the delivery setting.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }
}
