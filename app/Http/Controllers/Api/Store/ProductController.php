<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\IndexProductRequest;
use App\Http\Resources\Store\ProductDetailResource;
use App\Http\Resources\Store\ProductListResource;
use App\Repositories\Contracts\MarketplaceRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly MarketplaceRepositoryInterface $marketplaceRepository,
    ) {}

    public function index(IndexProductRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $filters = $request->filters();

            $products = $this->marketplaceRepository->paginateProducts(
                (int) $member->cooperative_id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'products' => ProductListResource::collection($products),
                ],
                $products,
                'Daftar produk berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar produk', $e);
        }
    }

    public function show(Request $request, string $identifier): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $product = $this->marketplaceRepository->findActiveProduct(
                (int) $member->cooperative_id,
                $identifier,
            );

            if (! $product) {
                return $this->notFoundResponse('Produk tidak ditemukan', 'product.not_found');
            }

            return $this->resourceResponse(new ProductDetailResource($product), 'Detail produk berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail produk', $e);
        }
    }
}
