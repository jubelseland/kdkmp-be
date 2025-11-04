<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProductCategory;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class ProductCategoryController extends Controller
{
  /**
   * Get list of product categories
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

      $categories = $query->get();

      $formattedCategories = $categories->map(function ($category) use ($includeChildren) {
        $data = [
          'id' => $category->id,
          'name' => $category->name,
          'slug' => $category->slug,
          'description' => $category->description,
          'icon' => $category->icon ? asset('storage/' . $category->icon) : null,
          'type' => $category->type,
          'is_active' => $category->is_active,
          'display_order' => $category->display_order,
          'parent_id' => $category->parent_id,
        ];

        // Include parent category info if exists
        if ($category->parent_id && $category->parent) {
          $data['parent'] = [
            'id' => $category->parent->id,
            'name' => $category->parent->name,
            'slug' => $category->parent->slug,
            'type' => $category->parent->type,
          ];
        }

        // Include children if requested
        if ($includeChildren) {
          $data['children'] = $category->children()
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('name')
            ->get()
            ->map(function ($child) {
              return [
                'id' => $child->id,
                'name' => $child->name,
                'slug' => $child->slug,
                'description' => $child->description,
                'icon' => $child->icon ? asset('storage/' . $child->icon) : null,
                'type' => $child->type,
                'display_order' => $child->display_order,
              ];
            });
        } else {
          // Just include children count
          $data['children_count'] = $category->children()->where('is_active', true)->count();
        }

        return $data;
      });

      return response()->json([
        'success' => true,
        'message' => 'Daftar kategori produk berhasil diambil',
        'data' => [
          'categories' => $formattedCategories,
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
   * Get category detail by ID or slug
   * 
   * @param string $identifier
   * @return JsonResponse
   */
  public function show(string $identifier): JsonResponse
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

      // Get active children
      $activeChildren = $category->children()
        ->where('is_active', true)
        ->orderBy('display_order')
        ->orderBy('name')
        ->get();

      $data = [
        'id' => $category->id,
        'name' => $category->name,
        'slug' => $category->slug,
        'description' => $category->description,
        'icon' => $category->icon ? asset('storage/' . $category->icon) : null,
        'type' => $category->type,
        'is_active' => $category->is_active,
        'display_order' => $category->display_order,
        'parent_id' => $category->parent_id,
        'parent' => $category->parent ? [
          'id' => $category->parent->id,
          'name' => $category->parent->name,
          'slug' => $category->parent->slug,
          'type' => $category->parent->type,
          'icon' => $category->parent->icon ? asset('storage/' . $category->parent->icon) : null,
        ] : null,
        'children' => $activeChildren->map(function ($child) {
          return [
            'id' => $child->id,
            'name' => $child->name,
            'slug' => $child->slug,
            'description' => $child->description,
            'icon' => $child->icon ? asset('storage/' . $child->icon) : null,
            'type' => $child->type,
            'display_order' => $child->display_order,
          ];
        }),
        'children_count' => $activeChildren->count(),
        'created_at' => $category->created_at->format('Y-m-d H:i:s'),
        'updated_at' => $category->updated_at->format('Y-m-d H:i:s'),
      ];

      return response()->json([
        'success' => true,
        'message' => 'Detail kategori produk berhasil diambil',
        'data' => $data,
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
