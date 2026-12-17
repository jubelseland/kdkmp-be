<?php

declare(strict_types=1);

namespace App\Http\Resources\Order;

use App\Http\Resources\ApiJsonResource;
use App\Models\Cart;
use App\Models\Store;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

/**
 * @property array{
 *     store: Store,
 *     items: list<array{cart: Cart, effective_price: float}>,
 *     store_total: float
 * } $resource
 */
class CartStoreGroupResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $store = $this->resource['store'];
        $items = $this->resource['items'];

        return [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'store_type' => $store->store_type,
                'logo' => MediaUrl::fromKey($store->logo),
            ],
            /** @var list<CartItemResource> */
            'items' => collect($items)->map(
                fn (array $item) => (new CartItemResource($item['cart'], $item['effective_price']))->resolve($request)
            )->all(),
            'store_total' => (float) $this->resource['store_total'],
        ];
    }
}
