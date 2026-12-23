<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\OrderOperationException;
use App\Models\Cart;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Store;
use App\Models\User;
use App\Repositories\Contracts\CartRepositoryInterface;
use App\Repositories\Contracts\MarketplaceRepositoryInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CartService
{
    public function __construct(
        private readonly MarketplaceRepositoryInterface $marketplaceRepository,
        private readonly CartRepositoryInterface $cartRepository,
    ) {}

    /**
     * @param  array{type?: list<string>|null}  $filters
     * @return array{
     *     groups: list<array{store: Store, items: list<array{cart: Cart, effective_price: float}>, store_total: float}>,
     *     summary: array{total_items: int, total_amount: float, total_stores: int}
     * }
     */
    public function getGroupedCart(User $buyer, array $filters = []): array
    {
        $cartItems = $this->cartRepository->getByBuyer(
            $buyer,
            $filters['type'] ?? null,
            ['product.store', 'product.categories', 'productUnit'],
        );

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
                $effectivePrice = $this->resolveEffectivePrice($item, $buyer->buyingMember()?->id);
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
    public function addItem(User $buyer, int $productId, int $quantity, ?int $productUnitId = null): array
    {
        $product = $this->marketplaceRepository->findActiveProduct(
            (int) $buyer->shoppingCooperativeId(),
            (string) $productId,
        );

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

        $cartItem = DB::transaction(function () use ($buyer, $product, $productUnit, $quantity): Cart {
            // Kunci akun agar dua permintaan bersamaan tidak membuat baris ganda.
            User::query()->whereKey($buyer->id)->lockForUpdate()->first();

            $existingCart = $this->cartRepository->findWithTrashedByBuyerProductUnit(
                $buyer,
                (int) $product->id,
                (int) $productUnit->id,
            );

            $currentQuantity = ($existingCart && ! $existingCart->trashed())
                ? (int) $existingCart->quantity
                : 0;

            $totalQuantity = $currentQuantity + $quantity;
            // Stok dicek dari total semua satuan produk ini di keranjang (mis. 1 pcs + 1 karton).
            $otherUnitsBaseQuantity = $this->cartRepository->baseQuantityInOtherUnits($buyer, (int) $product->id, null, (int) $productUnit->id);
            $requestedBaseQuantity = $totalQuantity * (int) $productUnit->conversion_factor + $otherUnitsBaseQuantity;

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

            $created = $this->cartRepository->create([
                'user_id' => $buyer->id,
                'member_id' => $buyer->member?->id,
                'product_id' => $product->id,
                'product_unit_id' => $productUnit->id,
                'quantity' => $quantity,
            ]);

            return $created->load(['product.store', 'product.categories', 'productUnit']);
        });

        return [
            'cart' => $cartItem,
            'effective_price' => $this->resolveEffectivePrice($cartItem, $buyer->buyingMember()?->id),
        ];
    }

    /**
     * @return array{cart: Cart, effective_price: float}
     */
    public function updateItem(User $buyer, int $cartItemId, int $quantity): array
    {
        $cartItem = $this->cartRepository->findByBuyer(
            $buyer,
            $cartItemId,
            ['product', 'productUnit'],
        );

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
        $requestedBaseQuantity = $quantity * $conversionFactor
            + $this->cartRepository->baseQuantityInOtherUnits($buyer, (int) $product->id, (int) $cartItem->id);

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
            'effective_price' => $this->resolveEffectivePrice($cartItem, $buyer->buyingMember()?->id),
        ];
    }

    public function removeItem(User $buyer, int $cartItemId): void
    {
        $cartItem = $this->cartRepository->findByBuyer($buyer, $cartItemId);

        if (! $cartItem) {
            throw OrderOperationException::notFound(
                'Item keranjang tidak ditemukan',
                'order.cart_item_not_found',
            );
        }

        $cartItem->delete();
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

    private function resolveEffectivePrice(Cart $cartItem, ?int $memberId): float
    {
        $productUnit = $cartItem->productUnit;
        if ($productUnit) {
            return $productUnit->effectivePrice((int) $cartItem->quantity, $memberId);
        }

        return $cartItem->product->effectiveSellingPriceForMember($memberId);
    }
}
