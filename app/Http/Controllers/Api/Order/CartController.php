<?php

namespace App\Http\Controllers\Api\Order;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Product;
use App\Support\MediaUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    /**
     * Get cart items
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $member = $user->member;

            if (! $member) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data anggota tidak ditemukan',
                ], 404);
            }

            // Filter by product type (optional) - untuk memisahkan cart sembako dan apotek
            $productType = $request->get('type'); // grocery, pharmacy, general

            // Use relationship for better query optimization
            $cartItems = $member->cartItems()
                ->with(['product.store', 'product.categories']);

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
                    $effectivePrice = $product->effectiveSellingPriceForMember($member->id);
                    $itemTotal = $item->quantity * $effectivePrice;
                    $storeTotal += $itemTotal;
                    $totalAmount += $itemTotal;
                    $totalItems += $item->quantity;

                    // Check if product is still available
                    $isAvailable = $product->is_active && $product->stock_quantity > 0;
                    $maxQuantity = $isAvailable ? $product->stock_quantity : $item->quantity;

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
                        'unit_price' => $effectivePrice,
                        'total_price' => (float) $itemTotal,
                        'is_available' => $isAvailable,
                        'max_quantity' => $maxQuantity,
                        'created_at' => $item->created_at->format('Y-m-d H:i:s'),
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

            return response()->json([
                'success' => true,
                'message' => 'Keranjang berhasil diambil',
                'data' => [
                    'cart' => $formattedItems,
                    'summary' => [
                        'total_items' => $totalItems,
                        'total_amount' => (float) $totalAmount,
                        'total_stores' => count($formattedItems),
                    ],
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil keranjang',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Add item to cart
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $member = $user->member;

            if (! $member) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data anggota tidak ditemukan',
                ], 404);
            }

            $request->validate([
                'product_id' => 'required|exists:products,id',
                'quantity' => 'required|integer|min:1',
            ]);

            $product = Product::where('cooperative_id', $member->cooperative_id)
                ->where('is_active', true)
                ->find($request->product_id);

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Produk tidak ditemukan atau tidak aktif',
                ], 404);
            }

            DB::beginTransaction();

            // Check if product already in cart (using withTrashed to check soft deleted)
            $existingCart = Cart::withTrashed()
                ->where('member_id', $member->id)
                ->where('product_id', $request->product_id)
                ->first();

            $currentQuantity = 0;
            if ($existingCart && ! $existingCart->trashed()) {
                $currentQuantity = $existingCart->quantity;
            }

            $totalQuantity = $currentQuantity + $request->quantity;

            // Check stock availability (considering existing cart quantity)
            if ($totalQuantity > $product->stock_quantity) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Jumlah melebihi stok yang tersedia. Stok tersedia: '.$product->stock_quantity,
                ], 422);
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
                    'quantity' => $request->quantity,
                ]);
            }

            DB::commit();

            $cartItem->load(['product.store', 'product.categories']);

            $effectivePrice = $cartItem->product->effectiveSellingPriceForMember($member->id);

            return response()->json([
                'success' => true,
                'message' => 'Produk berhasil ditambahkan ke keranjang',
                'data' => [
                    'cart_item' => [
                        'id' => $cartItem->id,
                        'product' => [
                            'id' => $cartItem->product->id,
                            'name' => $cartItem->product->name,
                            ...$this->memberStorefrontProductPrices($cartItem->product, $effectivePrice),
                        ],
                        'quantity' => $cartItem->quantity,
                        'unit_price' => $effectivePrice,
                        'total_price' => (float) ($cartItem->quantity * $effectivePrice),
                    ],
                ],
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Gagal menambahkan produk ke keranjang',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update cart item quantity
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $user = Auth::user();
            $member = $user->member;

            if (! $member) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data anggota tidak ditemukan',
                ], 404);
            }

            $request->validate([
                'quantity' => 'required|integer|min:1',
            ]);

            $cartItem = Cart::where('member_id', $member->id)
                ->with('product')
                ->find($id);

            if (! $cartItem) {
                return response()->json([
                    'success' => false,
                    'message' => 'Item keranjang tidak ditemukan',
                ], 404);
            }

            $product = $cartItem->product;

            // Check if product is still active
            if (! $product->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'Produk tidak aktif lagi',
                ], 422);
            }

            // Check stock availability
            if ($product->stock_quantity < $request->quantity) {
                return response()->json([
                    'success' => false,
                    'message' => 'Stok produk tidak mencukupi. Stok tersedia: '.$product->stock_quantity,
                ], 422);
            }

            $cartItem->update(['quantity' => $request->quantity]);

            $effectivePrice = $product->effectiveSellingPriceForMember($member->id);

            return response()->json([
                'success' => true,
                'message' => 'Jumlah item berhasil diupdate',
                'data' => [
                    'cart_item' => [
                        'id' => $cartItem->id,
                        'product' => [
                            'id' => $product->id,
                            'name' => $product->name,
                            ...$this->memberStorefrontProductPrices($product, $effectivePrice),
                        ],
                        'quantity' => $cartItem->quantity,
                        'unit_price' => $effectivePrice,
                        'total_price' => (float) ($cartItem->quantity * $effectivePrice),
                    ],
                ],
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal update item keranjang',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove item from cart
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $user = Auth::user();
            $member = $user->member;

            if (! $member) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data anggota tidak ditemukan',
                ], 404);
            }

            $cartItem = Cart::where('member_id', $member->id)->find($id);

            if (! $cartItem) {
                return response()->json([
                    'success' => false,
                    'message' => 'Item keranjang tidak ditemukan',
                ], 404);
            }

            $cartItem->delete();

            return response()->json([
                'success' => true,
                'message' => 'Item berhasil dihapus dari keranjang',
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus item dari keranjang',
                'error' => $e->getMessage(),
            ], 500);
        }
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
