<?php

namespace App\Http\Controllers\Api\Order;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\MediaUrl;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CartController extends Controller
{
    use ApiResponse;

    /**
     * Get cart items
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            // Filter by product type (optional) - untuk memisahkan cart sembako dan apotek
            $productType = $request->get('type'); // grocery, pharmacy, general

            // Use relationship for better query optimization
            $cartItems = $member->cartItems()
                ->with(['product.store', 'product.categories', 'productUnit']);

            // Filter by product type jika ada
            if ($productType) {
                $types = is_array($productType) ? $productType : [$productType];
                $cartItems->whereHas('product', function ($q) use ($types) {
                    $q->whereIn('type', $types);
                });
            }

            $cartItems = $cartItems->get();

            $groupedByStore = $cartItems->groupBy(function ($item) {
                return $item->product->store_id;
            });

            $formattedItems = [];
            $totalAmount = 0;
            $totalItems = 0;

            foreach ($groupedByStore as $storeId => $items) {
                $store = $items->first()->product->store;
                $storeTotal = 0;
                $storeItems = [];

                foreach ($items as $item) {
                    $product = $item->product;
                    $effectivePrice = $this->resolveCartEffectivePrice($item, $member->id);
                    $itemTotal = $item->quantity * $effectivePrice;
                    $storeTotal += $itemTotal;
                    $totalAmount += $itemTotal;
                    $totalItems += $item->quantity;

                    // Check if product is still available
                    $isAvailable = $product->is_active && $product->stock_quantity > 0;
                    $conversionFactor = max(1, (int) ($item->productUnit?->conversion_factor ?? 1));
                    $maxQuantity = $isAvailable
                        ? (int) floor($product->stock_quantity / $conversionFactor)
                        : $item->quantity;

                    $storeItems[] = [
                        'id' => $item->id,
                        'product' => [
                            'id' => $product->id,
                            'sku' => $product->sku,
                            'name' => $product->name,
                            'slug' => $product->slug,
                            ...$this->memberStorefrontProductPrices($product, $effectivePrice),
                            'unit' => $product->unit,
                            'stock_quantity' => $product->stock_quantity,
                            'type' => $product->type, // grocery, pharmacy, general
                            'images' => $product->images ? array_map(function ($image) {
                                return MediaUrl::fromKey($image);
                            }, $product->images) : [],
                            'is_active' => $product->is_active,
                        ],
                        'quantity' => $item->quantity,
                        'product_unit' => $item->productUnit ? [
                            'id' => $item->productUnit->id,
                            'label' => $item->productUnit->label,
                            'unit' => $item->productUnit->unit,
                            'conversion_factor' => (int) $item->productUnit->conversion_factor,
                        ] : null,
                        'unit_price' => $effectivePrice,
                        'total_price' => (float) $itemTotal,
                        'is_available' => $isAvailable,
                        'max_quantity' => $maxQuantity,
                        'created_at' => $item->created_at?->toISOString(),
                    ];
                }

                $formattedItems[] = [
                    'store' => [
                        'id' => $store->id,
                        'name' => $store->name,
                        'slug' => $store->slug,
                        'store_type' => $store->store_type,
                        'logo' => MediaUrl::fromKey($store->logo),
                    ],
                    'items' => $storeItems,
                    'store_total' => (float) $storeTotal,
                ];
            }

            return $this->successResponse([
                'cart' => $formattedItems,
                'summary' => [
                    'total_items' => $totalItems,
                    'total_amount' => (float) $totalAmount,
                    'total_stores' => count($formattedItems),
                ],
            ], 'Keranjang berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil keranjang', $e);
        }
    }

    /**
     * Add item to cart
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $request->validate([
                'product_id' => 'required|exists:products,id',
                'quantity' => 'required|integer|min:1',
                'product_unit_id' => 'nullable|integer|exists:product_units,id',
            ]);

            $product = Product::where('cooperative_id', $member->cooperative_id)
                ->where('is_active', true)
                ->find($request->product_id);

            if (! $product) {
                return $this->notFoundResponse('Produk tidak ditemukan atau tidak aktif');
            }

            $productUnit = $this->resolveRequestedProductUnit(
                product: $product,
                productUnitId: $request->integer('product_unit_id')
            );

            if (! $productUnit) {
                return $this->errorResponse('Satuan produk tidak valid atau tidak aktif', 422);
            }

            DB::beginTransaction();

            // Check if product already in cart (using withTrashed to check soft deleted)
            $existingCart = Cart::withTrashed()
                ->where('member_id', $member->id)
                ->where('product_id', $request->product_id)
                ->where('product_unit_id', $productUnit->id)
                ->first();

            $currentQuantity = 0;
            if ($existingCart && ! $existingCart->trashed()) {
                $currentQuantity = $existingCart->quantity;
            }

            $totalQuantity = $currentQuantity + $request->quantity;
            $requestedBaseQuantity = $totalQuantity * (int) $productUnit->conversion_factor;

            // Validasi stok dalam base unit, bukan dalam satuan cart.
            if ($requestedBaseQuantity > $product->stock_quantity) {
                DB::rollBack();

                return $this->errorResponse('Jumlah melebihi stok yang tersedia. Stok tersedia: '.$product->stock_quantity, 422);
            }

            if ($existingCart) {
                if ($existingCart->trashed()) {
                    // Restore if soft deleted
                    $existingCart->restore();
                }

                $existingCart->update(['quantity' => $totalQuantity]);
                $cartItem = $existingCart;
            } else {
                $cartItem = Cart::create([
                    'member_id' => $member->id,
                    'product_id' => $request->product_id,
                    'product_unit_id' => $productUnit->id,
                    'quantity' => $request->quantity,
                ]);
            }

            DB::commit();

            $cartItem->load(['product.store', 'product.categories', 'productUnit']);

            $effectivePrice = $this->resolveCartEffectivePrice($cartItem, $member->id);

            return $this->createdResponse([
                'cart_item' => [
                    'id' => $cartItem->id,
                    'product' => [
                        'id' => $cartItem->product->id,
                        'name' => $cartItem->product->name,
                        ...$this->memberStorefrontProductPrices($cartItem->product, $effectivePrice),
                    ],
                    'quantity' => $cartItem->quantity,
                    'product_unit' => [
                        'id' => $productUnit->id,
                        'label' => $productUnit->label,
                        'unit' => $productUnit->unit,
                        'conversion_factor' => (int) $productUnit->conversion_factor,
                    ],
                    'unit_price' => $effectivePrice,
                    'total_price' => (float) ($cartItem->quantity * $effectivePrice),
                ],
            ], 'Produk berhasil ditambahkan ke keranjang');
        } catch (\Throwable $e) {
            DB::rollBack();

            return $this->serverErrorResponse('Gagal menambahkan produk ke keranjang', $e);
        }
    }

    /**
     * Update cart item quantity
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $request->validate([
                'quantity' => 'required|integer|min:1',
            ]);

            $cartItem = Cart::where('member_id', $member->id)
                ->with(['product', 'productUnit'])
                ->find($id);

            if (! $cartItem) {
                return $this->notFoundResponse('Item keranjang tidak ditemukan');
            }

            $product = $cartItem->product;

            // Check if product is still active
            if (! $product->is_active) {
                return $this->errorResponse('Produk tidak aktif lagi', 422);
            }

            // Check stock availability
            $conversionFactor = max(1, (int) ($cartItem->productUnit?->conversion_factor ?? 1));
            $requestedBaseQuantity = $request->quantity * $conversionFactor;

            if ($product->stock_quantity < $requestedBaseQuantity) {
                return $this->errorResponse('Stok produk tidak mencukupi. Stok tersedia: '.$product->stock_quantity, 422);
            }

            $cartItem->update(['quantity' => $request->quantity]);

            $effectivePrice = $this->resolveCartEffectivePrice($cartItem->fresh(['product', 'productUnit']), $member->id);

            return $this->successResponse([
                'cart_item' => [
                    'id' => $cartItem->id,
                    'product' => [
                        'id' => $product->id,
                        'name' => $product->name,
                        ...$this->memberStorefrontProductPrices($product, $effectivePrice),
                    ],
                    'quantity' => $cartItem->quantity,
                    'product_unit' => $cartItem->productUnit ? [
                        'id' => $cartItem->productUnit->id,
                        'label' => $cartItem->productUnit->label,
                        'unit' => $cartItem->productUnit->unit,
                        'conversion_factor' => (int) $cartItem->productUnit->conversion_factor,
                    ] : null,
                    'unit_price' => $effectivePrice,
                    'total_price' => (float) ($cartItem->quantity * $effectivePrice),
                ],
            ], 'Jumlah item berhasil diupdate');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal update item keranjang', $e);
        }
    }

    /**
     * Remove item from cart
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $cartItem = Cart::where('member_id', $member->id)->find($id);

            if (! $cartItem) {
                return $this->notFoundResponse('Item keranjang tidak ditemukan');
            }

            $cartItem->delete();

            return $this->successResponse(null, 'Item berhasil dihapus dari keranjang');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghapus item dari keranjang', $e);
        }
    }

    private function resolveRequestedProductUnit(Product $product, ?int $productUnitId): ?ProductUnit
    {
        if ($productUnitId) {
            $unit = ProductUnit::query()
                ->whereKey($productUnitId)
                ->where('product_id', $product->id)
                ->where('cooperative_id', $product->cooperative_id)
                ->where('is_active', true)
                ->first();

            if ($unit) {
                return $unit;
            }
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

    private function resolveCartEffectivePrice(Cart $cartItem, int $memberId): float
    {
        $productUnit = $cartItem->productUnit;
        if ($productUnit) {
            return $productUnit->effectivePrice((int) $cartItem->quantity, $memberId);
        }

        return $cartItem->product->effectiveSellingPriceForMember($memberId);
    }

    /**
     * Potongan field harga produk untuk API toko anggota (sama konsep dengan ProductResource).
     *
     * @return array{selling_price: float, member_selling_price: float|null, effective_price: float}
     */
    private function memberStorefrontProductPrices(Product $product, float $effectiveUnitPrice): array
    {
        return [
            'selling_price' => $effectiveUnitPrice,
            'member_selling_price' => $product->member_selling_price !== null ? (float) $product->member_selling_price : null,
            'effective_price' => $effectiveUnitPrice,
        ];
    }
}
