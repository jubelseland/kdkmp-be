<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Resources\Store\ProductResource;
use App\Http\Resources\Store\StoreResource;
use App\Models\Store;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class StoreController extends Controller
{
  /**
   * Get list of stores (using Resource)
   *
   * @param Request $request
   * @return JsonResponse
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

      return response()->json([
        'success' => true,
        'message' => 'Daftar toko berhasil diambil',
        'data' => [
          'stores' => StoreResource::collection($stores),
          'pagination' => [
            'current_page' => $stores->currentPage(),
            'last_page' => $stores->lastPage(),
            'per_page' => $stores->perPage(),
            'total' => $stores->total(),
            'from' => $stores->firstItem(),
            'to' => $stores->lastItem(),
          ],
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar toko',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Get store detail by ID (using Resource)
   *
   * @param Request $request
   * @param int $id
   * @return JsonResponse
   */
  public function show(Request $request, int $id): JsonResponse
  {
    try {
      // Member is injected by EnsureMemberExists middleware
      $member = $request->attributes->get('member');

      $store = Store::where('cooperative_id', $member->cooperative_id)
        ->where('is_active', true)
        ->find($id);

      if (!$store) {
        return response()->json([
          'success' => false,
          'message' => 'Toko tidak ditemukan',
        ], 404);
      }

      return response()->json([
        'success' => true,
        'message' => 'Detail toko berhasil diambil',
        'data' => new StoreResource($store),
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail toko',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Get products by store (using Resource)
   *
   * @param Request $request
   * @param int $id
   * @return JsonResponse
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

      if (!$store) {
        return response()->json([
          'success' => false,
          'message' => 'Toko tidak ditemukan',
        ], 404);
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

      return response()->json([
        'success' => true,
        'message' => 'Daftar produk toko berhasil diambil',
        'data' => [
          'store' => [
            'id' => $store->id,
            'name' => $store->name,
            'store_type' => $store->store_type,
          ],
          'products' => ProductResource::collection($products),
          'pagination' => [
            'current_page' => $products->currentPage(),
            'last_page' => $products->lastPage(),
            'per_page' => $products->perPage(),
            'total' => $products->total(),
            'from' => $products->firstItem(),
            'to' => $products->lastItem(),
          ],
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar produk toko',
        'error' => $e->getMessage(),
      ], 500);
    }
  }
}
