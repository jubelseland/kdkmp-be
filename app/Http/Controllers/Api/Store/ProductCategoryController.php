<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Resources\Store\ProductCategoryResource;
use App\Models\ProductCategory;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCategoryController extends Controller
{
    use ApiResponse;

    /**
     * Get list of product categories (using Resource)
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

            return $this->successResponse([
                'categories' => ProductCategoryResource::collection($categories),
            ], 'Daftar kategori produk berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar kategori produk', $e);
        }
    }

    /**
     * Get category detail by ID or slug (using Resource)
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

            if (! $category) {
                return $this->notFoundResponse('Kategori produk tidak ditemukan');
            }

            return $this->resourceResponse(new ProductCategoryResource($category), 'Detail kategori produk berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail kategori produk', $e);
        }
    }
}
