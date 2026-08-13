<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductUnitTier extends Model
{
    protected $fillable = [
        'product_unit_id',
        'min_quantity',
        'price',
        'member_price',
    ];

    protected function casts(): array
    {
        return [
            'min_quantity' => 'integer',
            'price' => 'decimal:2',
            'member_price' => 'decimal:2',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function productUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class);
    }
}
