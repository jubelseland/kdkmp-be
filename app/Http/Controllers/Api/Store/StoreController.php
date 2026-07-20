<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Resources\Store\ProductListResource;
use App\Http\Resources\Store\StoreResource;
use App\Models\Product;
use App\Models\Store;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreController extends Controller
{
    use ApiResponse;

    /**
     * Get list of stores (using Resource)
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $perPage = $request->get('per_page', 15);
            $storeType = $request->get('type');
            $isActive = $request->get('is_active', true);

            $query = Store::where('cooperative_id', $member->cooperative_id)
                ->where('is_active', $isActive)
                ->orderBy('display_order')
                ->orderBy('name');

            if ($storeType) {
                $types = is_array($storeType) ? $storeType : [$storeType];
                $query->whereIn('store_type', $types);
            }

            $stores = $query->paginate($perPage);

            return $this->paginatedSuccessResponse(
                [
                    'stores' => StoreResource::collection($stores),
                ],
                $stores,
                'Daftar toko berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar toko', $e);
        }
    }

    /**
     * Get store detail by ID (using Resource)
     */
    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $store = Store::where('cooperative_id', $member->cooperative_id)
                ->where('is_active', true)
                ->find($id);

            if (! $store) {
                return $this->notFoundResponse('Toko tidak ditemukan', 'store.not_found');
            }

            return $this->resourceResponse(new StoreResource($store), 'Detail toko berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail toko', $e);
        }
    }

    /**
     * Get products by store (using Resource)
     */
    public function products(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $store = Store::where('cooperative_id', $member->cooperative_id)
                ->where('is_active', true)
                ->find($id);

            if (! $store) {
                return $this->notFoundResponse('Toko tidak ditemukan', 'store.not_found');
            }

            $perPage = $request->get('per_page', 15);
            $isFeatured = $request->get('is_featured');
            $inStock = $request->get('in_stock', true);

            $query = Product::where('store_id', $id)
                ->where('is_active', true)
                ->with(['categories', 'units.tiers']);

            if ($isFeatured !== null) {
                $query->where('is_featured', $isFeatured);
            }

            if ($inStock) {
                $query->where('stock_quantity', '>', 0);
            }

            $products = $query->orderBy('is_featured', 'desc')
                ->orderBy('name')
                ->paginate($perPage);

            return $this->paginatedSuccessResponse(
                [
                    'store' => [
                        'id' => $store->id,
                        'name' => $store->name,
                        'store_type' => $store->store_type,
                    ],
                    'products' => ProductListResource::collection($products),
                ],
                $products,
                'Daftar produk toko berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar produk toko', $e);
        }
    }
}
