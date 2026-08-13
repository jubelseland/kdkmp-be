<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosTransactionDetail extends Model
{
    protected $fillable = [
        'pos_transaction_id',
        'product_id',
        'product_name',
        'sku',
        'product_unit_id',
        'unit_label',
        'conversion_factor',
        'quantity',
        'unit_price',
        'cost_price',
        'discount_per_item',
        'subtotal',
        'profit',
    ];

    protected $casts = [
        'product_unit_id' => 'integer',
        'conversion_factor' => 'integer',
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'discount_per_item' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'profit' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the transaction that owns the detail.
     */
    public function posTransaction(): BelongsTo
    {
        return $this->belongsTo(PosTransaction::class);
    }

    /**
     * Get the product.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the product with trashed (including soft-deleted products).
     * Useful for viewing historical data.
     */
    public function productWithTrashed(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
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
     * Get the profit formatted as currency.
     */
    public function getProfitFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->profit, 0, ',', '.');
    }

    /**
     * Get the total line amount (quantity × unit_price).
     */
    public function getTotalLineAmountAttribute(): float
    {
        return $this->quantity * $this->unit_price;
    }
}
