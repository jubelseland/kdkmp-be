<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cart extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'member_id',
        'product_id',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'integer',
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
        return 'Rp ' . number_format($this->getTotalPriceAttribute(), 0, ',', '.');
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
        return 'Rp ' . number_format($this->getUnitPriceAttribute(), 0, ',', '.');
    }

    /**
     * Get the product type currently in the cart for a member.
     * Returns the product type if cart has items, null if cart is empty.
     *
     * @param int $memberId
     * @return string|null 'grocery', 'pharmacy', 'general', or null
     */
    public static function getCartProductType(int $memberId): ?string
    {
        $cartItem = self::where('member_id', $memberId)
            ->with('product')
            ->first();

        return $cartItem ? $cartItem->product->type : null;
    }

    /**
     * Get Indonesian label for product type.
     *
     * @param string $type
     * @return string
     */
    public static function getProductTypeLabel(string $type): string
    {
        $labels = [
            'grocery' => 'sembako',
            'pharmacy' => 'apotek',
        ];

        return $labels[$type] ?? $type;
    }

    /**
     * Check if adding a product would violate the product type restriction.
     * Returns true if the product can be added, false otherwise.
     *
     * @param int $memberId
     * @param string $productType
     * @return bool
     */
    public static function canAddProductType(int $memberId, string $productType): bool
    {
        $currentType = self::getCartProductType($memberId);

        // If cart is empty, any product can be added
        if ($currentType === null) {
            return true;
        }

        // Only allow same product type
        return $currentType === $productType;
    }
}
