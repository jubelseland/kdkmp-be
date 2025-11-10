<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Resources\Store\ProductResource;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class ProductController extends Controller
{
  /**
   * Get list of products (using Resource)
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
      $storeId = $request->get('store_id');
      $categoryId = $request->get('category_id');
      $productType = $request->get('type'); // grocery, pharmacy, general
      $isFeatured = $request->get('is_featured');
      $inStock = $request->get('in_stock', true);
      $search = $request->get('search');
      $sortBy = $request->get('sort_by', 'name'); // name, price_asc, price_desc, newest
      $minPrice = $request->get('min_price');
      $maxPrice = $request->get('max_price');

      $query = Product::where('cooperative_id', $member->cooperative_id)
        ->where('is_active', true)
        ->with(['store', 'categories']);

      // Filter by store
      if ($storeId) {
        $query->where('store_id', $storeId);
      }

      // Filter by category
      if ($categoryId) {
        $query->whereHas('categories', function ($q) use ($categoryId) {
          $q->where('product_categories.id', $categoryId);
        });
      }

      // Filter by product type
      if ($productType) {
        $types = is_array($productType) ? $productType : [$productType];
        $query->whereIn('type', $types);
      }

      // Filter by featured
      if ($isFeatured !== null) {
        $query->where('is_featured', $isFeatured);
      }

      // Filter by stock
      if ($inStock) {
        $query->where('stock_quantity', '>', 0);
      }

      // Search by name or SKU
      if ($search) {
        $query->where(function ($q) use ($search) {
          $q->where('name', 'like', "%{$search}%")
            ->orWhere('sku', 'like', "%{$search}%")
            ->orWhere('description', 'like', "%{$search}%");
        });
      }

      // Price range filter
      if ($minPrice !== null) {
        $query->where('selling_price', '>=', $minPrice);
      }
      if ($maxPrice !== null) {
        $query->where('selling_price', '<=', $maxPrice);
      }

      // Sorting
      switch ($sortBy) {
        case 'price_asc':
          $query->orderBy('selling_price', 'asc');
          break;
        case 'price_desc':
          $query->orderBy('selling_price', 'desc');
          break;
        case 'newest':
          $query->orderBy('created_at', 'desc');
          break;
        case 'name':
        default:
          $query->orderBy('is_featured', 'desc')
            ->orderBy('name', 'asc');
          break;
      }

      $products = $query->paginate($perPage);

      return response()->json([
        'success' => true,
        'message' => 'Daftar produk berhasil diambil',
        'data' => [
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
        'message' => 'Gagal mengambil daftar produk',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Get product detail by ID or slug (using Resource)
   *
   * @param Request $request
   * @param string $identifier
   * @return JsonResponse
   */
  public function show(Request $request, string $identifier): JsonResponse
  {
    try {
      // Member is injected by EnsureMemberExists middleware
      $member = $request->attributes->get('member');

      // Try to find by ID first, then by slug
      $product = Product::where('cooperative_id', $member->cooperative_id)
        ->where('is_active', true)
        ->where(function ($query) use ($identifier) {
          $query->where('id', $identifier)
            ->orWhere('slug', $identifier);
        })
        ->with(['store', 'categories'])
        ->first();

      if (!$product) {
        return response()->json([
          'success' => false,
          'message' => 'Produk tidak ditemukan',
        ], 404);
      }

      return response()->json([
        'success' => true,
        'message' => 'Detail produk berhasil diambil',
        'data' => new ProductResource($product),
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail produk',
        'error' => $e->getMessage(),
      ], 500);
    }
  }
}
