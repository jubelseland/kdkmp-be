<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryItem extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'inventory_id',
        'product_id',
        'cost_price',
        'stock',
        'quantity',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'cost_price' => 'decimal:2',
        'stock' => 'integer',
        'quantity' => 'integer',
    ];

    /**
     * Get the inventory that owns the item.
     */
    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class);
    }

    /**
     * Get the product for the item.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the subtotal (cost_price * quantity).
     */
    public function getSubtotalAttribute(): float
    {
        return $this->cost_price * $this->quantity;
    }

    /**
     * Get the stock after transaction.
     */
    public function getStockAfterAttribute(): int
    {
        $inventory = $this->inventory;

        if (!$inventory) {
            return $this->stock;
        }

        if ($inventory->type === 'in') {
            return $this->stock + $this->quantity;
        }

        if ($inventory->type === 'out') {
            return $this->stock - $this->quantity;
        }

        // For adjustment, quantity can be positive or negative
        return $this->stock + $this->quantity;
    }
}
