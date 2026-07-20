<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\IndexStoreProductRequest;
use App\Http\Requests\Store\IndexStoreRequest;
use App\Http\Resources\Store\ProductListResource;
use App\Http\Resources\Store\StoreResource;
use App\Repositories\Contracts\MarketplaceRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly MarketplaceRepositoryInterface $marketplaceRepository,
    ) {}

    public function index(IndexStoreRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $filters = $request->filters();

            $stores = $this->marketplaceRepository->paginateStores(
                (int) $member->cooperative_id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'stores' => StoreResource::collection($stores),
                ],
                $stores,
                'Daftar toko berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar toko', $e);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $store = $this->marketplaceRepository->findActiveStore(
                (int) $member->cooperative_id,
                $id,
            );

            if (! $store) {
                return $this->notFoundResponse('Toko tidak ditemukan', 'store.not_found');
            }

            return $this->resourceResponse(new StoreResource($store), 'Detail toko berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail toko', $e);
        }
    }

    public function products(IndexStoreProductRequest $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $store = $this->marketplaceRepository->findActiveStore(
                (int) $member->cooperative_id,
                $id,
            );

            if (! $store) {
                return $this->notFoundResponse('Toko tidak ditemukan', 'store.not_found');
            }

            $filters = $request->filters();

            $products = $this->marketplaceRepository->paginateStoreProducts(
                $id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'store' => [
                        'id' => $store->id,
                        'name' => $store->name,
                        'store_type' => $store->store_type,
                    ],
                    'products' => ProductListResource::collection($products),
                ],
                $products,
                'Daftar produk toko berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar produk toko', $e);
        }
    }
}
