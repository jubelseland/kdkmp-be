<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Resources\Store\ProductCategoryResource;
use App\Models\ProductCategory;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class ProductCategoryController extends Controller
{
  /**
   * Get list of product categories (using Resource)
   *
   * @param Request $request
   * @return JsonResponse
   */
  public function index(Request $request): JsonResponse
  {
    try {
      // Member is injected by EnsureMemberExists middleware
      $member = $request->attributes->get('member');

      $categoryType = $request->get('type'); // grocery, pharmacy, general
      $parentId = $request->get('parent_id'); // null for root categories, or specific parent_id
      $includeChildren = $request->get('include_children', false);

      $query = ProductCategory::where('cooperative_id', $member->cooperative_id)
        ->where('is_active', true)
        ->orderBy('display_order')
        ->orderBy('name');

      // Filter by category type
      if ($categoryType) {
        $types = is_array($categoryType) ? $categoryType : [$categoryType];
        $query->whereIn('type', $types);
      }

      // Filter by parent_id
      if ($parentId === null) {
        // Explicit request for root categories only
        $query->whereNull('parent_id');
      } elseif ($parentId !== '') {
        // Specific parent_id
        $query->where('parent_id', $parentId);
      }
      // If parent_id is not provided, show all categories

      // Eager load relationships if needed
      if ($includeChildren) {
        $query->with('children');
      }

      $categories = $query->get();

      return response()->json([
        'success' => true,
        'message' => 'Daftar kategori produk berhasil diambil',
        'data' => [
          'categories' => ProductCategoryResource::collection($categories),
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar kategori produk',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Get category detail by ID or slug (using Resource)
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
      $category = ProductCategory::where('cooperative_id', $member->cooperative_id)
        ->where('is_active', true)
        ->where(function ($query) use ($identifier) {
          $query->where('id', $identifier)
            ->orWhere('slug', $identifier);
        })
        ->with(['parent', 'children'])
        ->first();

      if (!$category) {
        return response()->json([
          'success' => false,
          'message' => 'Kategori produk tidak ditemukan',
        ], 404);
      }

      return response()->json([
        'success' => true,
        'message' => 'Detail kategori produk berhasil diambil',
        'data' => new ProductCategoryResource($category),
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail kategori produk',
        'error' => $e->getMessage(),
      ], 500);
    }
  }
}
