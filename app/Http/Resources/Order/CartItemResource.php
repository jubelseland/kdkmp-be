<?php

declare(strict_types=1);

namespace App\Http\Resources\Order;

use App\Http\Resources\ApiJsonResource;
use App\Models\Cart;
use App\Models\Product;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

/**
 * @mixin Cart
 */
class CartItemResource extends ApiJsonResource
{
    public function __construct(
        Cart $resource,
        private readonly float $effectivePrice,
        private readonly bool $detailed = true,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Cart $cart */
        $cart = $this->resource;
        $product = $cart->product;
        $itemTotal = (float) ($cart->quantity * $this->effectivePrice);

        $productUnit = ($cart->relationLoaded('productUnit') && $cart->productUnit)
            ? [
                'id' => $cart->productUnit->id,
                'label' => $cart->productUnit->label,
                'unit' => $cart->productUnit->unit,
                'conversion_factor' => (int) $cart->productUnit->conversion_factor,
            ]
            : null;

        $payload = [
            'id' => $cart->id,
            'product' => $this->productPayload($product),
            'quantity' => $cart->quantity,
            'product_unit' => $productUnit,
            'unit_price' => $this->effectivePrice,
            'total_price' => $itemTotal,
        ];

        if (! $this->detailed) {
            return $payload;
        }

        $isAvailable = $product->is_active && $product->stock_quantity > 0;
        $conversionFactor = max(1, (int) ($cart->productUnit?->conversion_factor ?? 1));

        return [
            ...$payload,
            'is_available' => $isAvailable,
            'max_quantity' => $isAvailable
                ? (int) floor($product->stock_quantity / $conversionFactor)
                : $cart->quantity,
            'created_at' => $cart->created_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function productPayload(Product $product): array
    {
        $prices = [
            'selling_price' => $this->effectivePrice,
            'member_selling_price' => $product->member_selling_price !== null
                ? (float) $product->member_selling_price
                : null,
            'effective_price' => $this->effectivePrice,
        ];

        if (! $this->detailed) {
            return [
                'id' => $product->id,
                'name' => $product->name,
                ...$prices,
            ];
        }

        return [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'slug' => $product->slug,
            ...$prices,
            'unit' => $product->unit,
            'stock_quantity' => $product->stock_quantity,
            'type' => $product->type,
            'images' => $product->images
                ? array_map(fn ($image) => MediaUrl::fromKey($image), $product->images)
                : [],
            'is_active' => $product->is_active,
        ];
    }
}
