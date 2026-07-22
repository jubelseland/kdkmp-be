<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\OrderOperationException;
use App\Models\Cart;
use App\Models\Member;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Store;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CartService
{
    /**
     * @param  array{type?: list<string>|null}  $filters
     * @return array{
     *     groups: list<array{store: Store, items: list<array{cart: Cart, effective_price: float}>, store_total: float}>,
     *     summary: array{total_items: int, total_amount: float, total_stores: int}
     * }
     */
    public function getGroupedCart(Member $member, array $filters = []): array
    {
        $cartItems = $this->loadCartItems($member, $filters['type'] ?? null);

        $groups = [];
        $totalAmount = 0.0;
        $totalItems = 0;

        $groupedByStore = $cartItems->groupBy(fn (Cart $item) => $item->product->store_id);

        foreach ($groupedByStore as $items) {
            /** @var Collection<int, Cart> $items */
            $store = $items->first()->product->store;
            $storeTotal = 0.0;
            $groupItems = [];

            foreach ($items as $item) {
                $effectivePrice = $this->resolveEffectivePrice($item, (int) $member->id);
                $itemTotal = $item->quantity * $effectivePrice;
                $storeTotal += $itemTotal;
                $totalAmount += $itemTotal;
                $totalItems += $item->quantity;

                $groupItems[] = [
                    'cart' => $item,
                    'effective_price' => $effectivePrice,
                ];
            }

            $groups[] = [
                'store' => $store,
                'items' => $groupItems,
                'store_total' => (float) $storeTotal,
            ];
        }

        return [
            'groups' => $groups,
            'summary' => [
                'total_items' => $totalItems,
                'total_amount' => (float) $totalAmount,
                'total_stores' => count($groups),
            ],
        ];
    }

    /**
     * @return array{cart: Cart, effective_price: float}
     */
    public function addItem(Member $member, int $productId, int $quantity, ?int $productUnitId = null): array
    {
        $product = Product::query()
            ->where('cooperative_id', $member->cooperative_id)
            ->where('is_active', true)
            ->find($productId);

        if (! $product) {
            throw OrderOperationException::notFound(
                'Produk tidak ditemukan atau tidak aktif',
                'order.product_not_found',
            );
        }

        $productUnit = $this->resolveRequestedProductUnit($product, $productUnitId);

        if (! $productUnit) {
            throw OrderOperationException::unprocessable(
                'Satuan produk tidak valid atau tidak aktif',
                'order.invalid_product_unit',
            );
        }

        $cartItem = DB::transaction(function () use ($member, $product, $productUnit, $quantity): Cart {
            $existingCart = Cart::withTrashed()
                ->where('member_id', $member->id)
                ->where('product_id', $product->id)
                ->where('product_unit_id', $productUnit->id)
                ->first();

            $currentQuantity = ($existingCart && ! $existingCart->trashed())
                ? (int) $existingCart->quantity
                : 0;

            $totalQuantity = $currentQuantity + $quantity;
            $requestedBaseQuantity = $totalQuantity * (int) $productUnit->conversion_factor;

            if ($requestedBaseQuantity > $product->stock_quantity) {
                throw OrderOperationException::unprocessable(
                    'Jumlah melebihi stok yang tersedia. Stok tersedia: '.$product->stock_quantity,
                    'order.insufficient_stock',
                );
            }

            if ($existingCart) {
                if ($existingCart->trashed()) {
                    $existingCart->restore();
                }

                $existingCart->update(['quantity' => $totalQuantity]);

                return $existingCart->fresh(['product.store', 'product.categories', 'productUnit']) ?? $existingCart;
            }

            $created = Cart::query()->create([
                'member_id' => $member->id,
                'product_id' => $product->id,
                'product_unit_id' => $productUnit->id,
                'quantity' => $quantity,
            ]);

            return $created->load(['product.store', 'product.categories', 'productUnit']);
        });

        return [
            'cart' => $cartItem,
            'effective_price' => $this->resolveEffectivePrice($cartItem, (int) $member->id),
        ];
    }

    /**
     * @return array{cart: Cart, effective_price: float}
     */
    public function updateItem(Member $member, int $cartItemId, int $quantity): array
    {
        $cartItem = Cart::query()
            ->where('member_id', $member->id)
            ->with(['product', 'productUnit'])
            ->find($cartItemId);

        if (! $cartItem) {
            throw OrderOperationException::notFound(
                'Item keranjang tidak ditemukan',
                'order.cart_item_not_found',
            );
        }

        $product = $cartItem->product;

        if (! $product->is_active) {
            throw OrderOperationException::unprocessable(
                'Produk tidak aktif lagi',
                'order.product_inactive',
            );
        }

        $conversionFactor = max(1, (int) ($cartItem->productUnit?->conversion_factor ?? 1));
        $requestedBaseQuantity = $quantity * $conversionFactor;

        if ($product->stock_quantity < $requestedBaseQuantity) {
            throw OrderOperationException::unprocessable(
                'Stok produk tidak mencukupi. Stok tersedia: '.$product->stock_quantity,
                'order.insufficient_stock',
            );
        }

        $cartItem->update(['quantity' => $quantity]);
        $cartItem = $cartItem->fresh(['product', 'productUnit']) ?? $cartItem;

        return [
            'cart' => $cartItem,
            'effective_price' => $this->resolveEffectivePrice($cartItem, (int) $member->id),
        ];
    }

    public function removeItem(Member $member, int $cartItemId): void
    {
        $cartItem = Cart::query()
            ->where('member_id', $member->id)
            ->find($cartItemId);

        if (! $cartItem) {
            throw OrderOperationException::notFound(
                'Item keranjang tidak ditemukan',
                'order.cart_item_not_found',
            );
        }

        $cartItem->delete();
    }

    /**
     * @param  list<string>|null  $types
     * @return Collection<int, Cart>
     */
    private function loadCartItems(Member $member, ?array $types = null): Collection
    {
        $query = $member->cartItems()
            ->with(['product.store', 'product.categories', 'productUnit']);

        if (! empty($types)) {
            $query->whereHas('product', function ($q) use ($types): void {
                $q->whereIn('type', $types);
            });
        }

        return $query->get();
    }

    private function resolveRequestedProductUnit(Product $product, ?int $productUnitId): ?ProductUnit
    {
        if ($productUnitId) {
            return ProductUnit::query()
                ->whereKey($productUnitId)
                ->where('product_id', $product->id)
                ->where('cooperative_id', $product->cooperative_id)
                ->where('is_active', true)
                ->first();
        }

        $default = ProductUnit::query()
            ->where('product_id', $product->id)
            ->where('cooperative_id', $product->cooperative_id)
            ->where('is_active', true)
            ->where('is_default', true)
            ->orderBy('sort_order')
            ->first();

        return $default ?? $product->ensureDefaultUnit();
    }

    private function resolveEffectivePrice(Cart $cartItem, int $memberId): float
    {
        $productUnit = $cartItem->productUnit;
        if ($productUnit) {
            return $productUnit->effectivePrice((int) $cartItem->quantity, $memberId);
        }

        return $cartItem->product->effectiveSellingPriceForMember($memberId);
    }
}
