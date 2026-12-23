<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBuyer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Cart extends Model
{
    use BelongsToBuyer;
    use SoftDeletes;

    protected $fillable = [
        'member_id',
        'user_id',
        'product_id',
        'product_unit_id',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'product_unit_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the member that owns the cart.
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the product in the cart.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Satuan produk yang dipilih di cart.
     */
    public function productUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class);
    }

    /**
     * Get the store for the cart item through product.
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id', 'id')
            ->through('product');
    }

    /**
     * Get the store through product relationship.
     */
    public function getStoreAttribute()
    {
        return $this->product->store;
    }

    /**
     * Scope a query to only include cart items for a specific member.
     */
    public function scopeForMember($query, $memberId)
    {
        return $query->where('member_id', $memberId);
    }

    /**
     * Get the total price for this cart item.
     */
    public function getTotalPriceAttribute(): float
    {
        return $this->quantity * $this->product->selling_price;
    }

    /**
     * Get the total price formatted as currency.
     */
    public function getTotalPriceFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->getTotalPriceAttribute(), 0, ',', '.');
    }

    /**
     * Get the unit price from product.
     */
    public function getUnitPriceAttribute(): float
    {
        return $this->product->selling_price;
    }

    /**
     * Get the unit price formatted as currency.
     */
    public function getUnitPriceFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->getUnitPriceAttribute(), 0, ',', '.');
    }
}
