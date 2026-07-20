<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\IndexProductCategoryRequest;
use App\Http\Resources\Store\ProductCategoryResource;
use App\Repositories\Contracts\MarketplaceRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCategoryController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly MarketplaceRepositoryInterface $marketplaceRepository,
    ) {}

    public function index(IndexProductCategoryRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $categories = $this->marketplaceRepository->listCategories(
                (int) $member->cooperative_id,
                $request->filters(),
            );

            return $this->successResponse([
                'categories' => ProductCategoryResource::collection($categories),
            ], 'Daftar kategori produk berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar kategori produk', $e);
        }
    }

    public function show(Request $request, string $identifier): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $category = $this->marketplaceRepository->findActiveCategory(
                (int) $member->cooperative_id,
                $identifier,
            );

            if (! $category) {
                return $this->notFoundResponse('Kategori produk tidak ditemukan', 'category.not_found');
            }

            return $this->resourceResponse(new ProductCategoryResource($category), 'Detail kategori produk berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail kategori produk', $e);
        }
    }
}
