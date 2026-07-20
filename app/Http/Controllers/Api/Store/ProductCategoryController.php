<?php

declare(strict_types=1);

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
            $member = $request->attributes->get('member');

            $categoryType = $request->get('type');
            $parentId = $request->get('parent_id');
            $includeChildren = $request->get('include_children', false);

            $query = ProductCategory::where('cooperative_id', $member->cooperative_id)
                ->where('is_active', true)
                ->withCount(['children as active_children_count' => fn ($q) => $q->where('is_active', true)])
                ->orderBy('display_order')
                ->orderBy('name');

            if ($categoryType) {
                $types = is_array($categoryType) ? $categoryType : [$categoryType];
                $query->whereIn('type', $types);
            }

            if ($parentId === null) {
                $query->whereNull('parent_id');
            } elseif ($parentId !== '') {
                $query->where('parent_id', $parentId);
            }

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
            $member = $request->attributes->get('member');

            $category = ProductCategory::where('cooperative_id', $member->cooperative_id)
                ->where('is_active', true)
                ->where(function ($query) use ($identifier) {
                    $query->where('id', $identifier)
                        ->orWhere('slug', $identifier);
                })
                ->with(['parent', 'children'])
                ->first();

            if (! $category) {
                return $this->notFoundResponse('Kategori produk tidak ditemukan', 'category.not_found');
            }

            return $this->resourceResponse(new ProductCategoryResource($category), 'Detail kategori produk berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail kategori produk', $e);
        }
    }
}
