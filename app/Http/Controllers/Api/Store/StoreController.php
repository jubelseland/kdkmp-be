<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Resources\Store\ProductResource;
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
            // Member is injected by EnsureMemberExists middleware
            $member = $request->attributes->get('member');

            $perPage = $request->get('per_page', 15);
            $storeType = $request->get('type'); // grocery, pharmacy, general
            $isActive = $request->get('is_active', true);

            $query = Store::where('cooperative_id', $member->cooperative_id)
                ->where('is_active', $isActive)
                ->orderBy('display_order')
                ->orderBy('name');

            // Filter by store type
            if ($storeType) {
                $types = is_array($storeType) ? $storeType : [$storeType];
                $query->whereIn('store_type', $types);
            }

            $stores = $query->paginate($perPage);

            return $this->successResponse(
                [
                    'stores' => StoreResource::collection($stores),
                ],
                'Daftar toko berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($stores),
                ]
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
            // Member is injected by EnsureMemberExists middleware
            $member = $request->attributes->get('member');

            $store = Store::where('cooperative_id', $member->cooperative_id)
                ->where('is_active', true)
                ->find($id);

            if (! $store) {
                return $this->notFoundResponse('Toko tidak ditemukan');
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
            // Member is injected by EnsureMemberExists middleware
            $member = $request->attributes->get('member');

            // Check if store exists and belongs to cooperative
            $store = Store::where('cooperative_id', $member->cooperative_id)
                ->where('is_active', true)
                ->find($id);

            if (! $store) {
                return $this->notFoundResponse('Toko tidak ditemukan');
            }

            $perPage = $request->get('per_page', 15);
            $isFeatured = $request->get('is_featured');
            $inStock = $request->get('in_stock', true);

            $query = Product::where('store_id', $id)
                ->where('is_active', true)
                ->with(['categories']);

            // Filter by featured
            if ($isFeatured !== null) {
                $query->where('is_featured', $isFeatured);
            }

            // Filter by stock
            if ($inStock) {
                $query->where('stock_quantity', '>', 0);
            }

            $products = $query->orderBy('is_featured', 'desc')
                ->orderBy('name')
                ->paginate($perPage);

            return $this->successResponse(
                [
                    'store' => [
                        'id' => $store->id,
                        'name' => $store->name,
                        'store_type' => $store->store_type,
                    ],
                    'products' => ProductResource::collection($products),
                ],
                'Daftar produk toko berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($products),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar produk toko', $e);
        }
    }
}
