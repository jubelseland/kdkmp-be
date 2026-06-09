<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Resources\Store\ProductResource;
use App\Models\Product;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    use ApiResponse;

    /**
     * Get list of products (using Resource)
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
                ->with(['store', 'categories', 'units.tiers']);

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

            return $this->successResponse(
                [
                    'products' => ProductResource::collection($products),
                ],
                'Daftar produk berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($products),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar produk', $e);
        }
    }

    /**
     * Get product detail by ID or slug (using Resource)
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
                ->with(['store', 'categories', 'units.tiers'])
                ->first();

            if (! $product) {
                return $this->notFoundResponse('Produk tidak ditemukan');
            }

            return $this->resourceResponse(new ProductResource($product), 'Detail produk berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail produk', $e);
        }
    }
}
