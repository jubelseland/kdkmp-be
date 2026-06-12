<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class OrderDetail extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'order_id',
        'product_id',
        'product_unit_id',
        'unit_label',
        'conversion_factor',
        'store_id',
        'product_name',
        'product_sku',
        'unit_price',
        'quantity',
        'subtotal',
        'cost_price',
        'notes',
    ];

    protected $casts = [
        'product_unit_id' => 'integer',
        'conversion_factor' => 'integer',
        'unit_price' => 'decimal:2',
        'quantity' => 'integer',
        'subtotal' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Ensure required foreign keys are populated before insert.
     */
    protected static function booted(): void
    {
        static::creating(function (OrderDetail $detail) {
            if (! empty($detail->product_id)) {
                $product = Product::query()->select('id', 'store_id', 'name', 'sku')->find($detail->product_id);
                if ($product) {
                    if (empty($detail->store_id)) {
                        $detail->store_id = $product->store_id;
                    }
                    if (empty($detail->product_name)) {
                        $detail->product_name = $product->name;
                    }
                    if (empty($detail->product_sku)) {
                        $detail->product_sku = $product->sku;
                    }
                }
            }
        });
    }

    /**
     * Get the order that owns the detail.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Get the product for the detail.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the unit snapshot reference (if available).
     */
    public function productUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class);
    }

    /**
     * Get the store for the detail.
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Scope a query to only include details for a specific order.
     */
    public function scopeForOrder($query, $orderId)
    {
        return $query->where('order_id', $orderId);
    }

    /**
     * Scope a query to only include details for a specific store.
     */
    public function scopeForStore($query, $storeId)
    {
        return $query->where('store_id', $storeId);
    }

    /**
     * Get the unit price formatted as currency.
     */
    public function getUnitPriceFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->unit_price, 0, ',', '.');
    }

    /**
     * Get the subtotal formatted as currency.
     */
    public function getSubtotalFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->subtotal, 0, ',', '.');
    }

    /**
     * Get the total price for this detail item.
     */
    public function getTotalPriceAttribute(): float
    {
        return $this->quantity * $this->unit_price;
    }

    /**
     * Get the total price formatted as currency.
     */
    public function getTotalPriceFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->getTotalPriceAttribute(), 0, ',', '.');
    }
}
