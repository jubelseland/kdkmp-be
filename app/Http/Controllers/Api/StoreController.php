<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class StoreController extends Controller
{
  /**
   * Get list of stores
   * 
   * @param Request $request
   * @return JsonResponse
   */
  public function index(Request $request): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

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

      $formattedStores = $stores->map(function ($store) {
        return [
          'id' => $store->id,
          'name' => $store->name,
          'slug' => $store->slug,
          'store_type' => $store->store_type,
          'description' => $store->description,
          'logo' => $store->logo ? asset('storage/' . $store->logo) : null,
          'address' => $store->address,
          'phone' => $store->phone,
          'operating_hours' => $store->operating_hours,
          'is_active' => $store->is_active,
          'display_order' => $store->display_order,
          'created_at' => $store->created_at->format('Y-m-d H:i:s'),
        ];
      });

      return response()->json([
        'success' => true,
        'message' => 'Daftar toko berhasil diambil',
        'data' => [
          'stores' => $formattedStores,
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
   * Get store detail by ID
   * 
   * @param int $id
   * @return JsonResponse
   */
  public function show(int $id): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

      $store = Store::where('cooperative_id', $member->cooperative_id)
        ->where('is_active', true)
        ->find($id);

      if (!$store) {
        return response()->json([
          'success' => false,
          'message' => 'Toko tidak ditemukan',
        ], 404);
      }

      $data = [
        'id' => $store->id,
        'name' => $store->name,
        'slug' => $store->slug,
        'store_type' => $store->store_type,
        'description' => $store->description,
        'logo' => $store->logo ? asset('storage/' . $store->logo) : null,
        'address' => $store->address,
        'phone' => $store->phone,
        'operating_hours' => $store->operating_hours,
        'is_active' => $store->is_active,
        'display_order' => $store->display_order,
        'created_at' => $store->created_at->format('Y-m-d H:i:s'),
        'updated_at' => $store->updated_at->format('Y-m-d H:i:s'),
      ];

      return response()->json([
        'success' => true,
        'message' => 'Detail toko berhasil diambil',
        'data' => $data,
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
   * Get products by store
   * 
   * @param Request $request
   * @param int $id
   * @return JsonResponse
   */
  public function products(Request $request, int $id): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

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
      $isActive = $request->get('is_active', true);
      $inStock = $request->get('in_stock', true);

      $query = Product::where('store_id', $id)
        ->where('is_active', $isActive)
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

      $formattedProducts = $products->map(function ($product) {
        return [
          'id' => $product->id,
          'sku' => $product->sku,
          'name' => $product->name,
          'slug' => $product->slug,
          'description' => $product->description,
          'selling_price' => (float) $product->selling_price,
          'unit' => $product->unit,
          'stock_quantity' => $product->stock_quantity,
          'weight' => $product->weight ? (float) $product->weight : null,
          'requires_prescription' => $product->requires_prescription,
          'expiry_date' => $product->expiry_date,
          'images' => $product->images ? array_map(function ($image) {
            return asset('storage/' . $image);
          }, $product->images) : [],
          'is_featured' => $product->is_featured,
          'is_active' => $product->is_active,
          'categories' => $product->categories->map(function ($category) {
            return [
              'id' => $category->id,
              'name' => $category->name,
              'slug' => $category->slug,
            ];
          }),
          'created_at' => $product->created_at->format('Y-m-d H:i:s'),
        ];
      });

      return response()->json([
        'success' => true,
        'message' => 'Daftar produk toko berhasil diambil',
        'data' => [
          'store' => [
            'id' => $store->id,
            'name' => $store->name,
            'store_type' => $store->store_type,
          ],
          'products' => $formattedProducts,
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

  /**
   * Get available store types
   * 
   * @return JsonResponse
   */
  public function types(): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

      // Get available store types from database
      $storeTypes = Store::where('cooperative_id', $member->cooperative_id)
        ->where('is_active', true)
        ->distinct()
        ->pluck('store_type')
        ->map(function ($type) {
          return [
            'value' => $type,
            'label' => $this->getStoreTypeLabel($type),
          ];
        })
        ->values();

      return response()->json([
        'success' => true,
        'message' => 'Jenis toko berhasil diambil',
        'data' => [
          'store_types' => $storeTypes,
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil jenis toko',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Get store type label in Indonesian
   * 
   * @param string $type
   * @return string
   */
  private function getStoreTypeLabel(string $type): string
  {
    $labels = [
      'grocery' => 'Toko Sembako',
      'pharmacy' => 'Apotek',
      'general' => 'Toko Umum',
    ];

    return $labels[$type] ?? ucfirst($type);
  }
}
