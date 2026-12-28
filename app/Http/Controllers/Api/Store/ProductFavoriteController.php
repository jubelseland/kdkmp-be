<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\IndexProductFavoriteRequest;
use App\Http\Requests\Store\StoreProductFavoriteRequest;
use App\Http\Resources\Store\ProductListResource;
use App\Models\Product;
use App\Models\ProductFavorite;
use App\Repositories\Contracts\MarketplaceRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Produk favorit milik akun pembeli (anggota maupun pelanggan umum).
 */
class ProductFavoriteController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly MarketplaceRepositoryInterface $marketplaceRepository,
    ) {}

    public function index(IndexProductFavoriteRequest $request): JsonResponse
    {
        try {
            $user = $request->user();

            $products = Product::query()
                ->ownGoods()
                ->where('cooperative_id', (int) $user->shoppingCooperativeId())
                ->where('is_active', true)
                ->whereHas('favorites', fn ($favorites) => $favorites->where('user_id', $user->id))
                ->with(['store', 'categories', 'units.tiers'])
                ->orderByDesc(
                    ProductFavorite::query()
                        ->select('created_at')
                        ->whereColumn('product_favorites.product_id', 'products.id')
                        ->where('product_favorites.user_id', $user->id)
                        ->limit(1)
                )
                ->paginate($request->perPage());

            return $this->paginatedSuccessResponse(
                ['products' => ProductListResource::collection($products)],
                $products,
                'Daftar produk favorit berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar produk favorit', $e);
        }
    }

    public function store(StoreProductFavoriteRequest $request): JsonResponse
    {
        try {
            $user = $request->user();

            $product = $this->marketplaceRepository->findActiveProduct(
                (int) $user->shoppingCooperativeId(),
                (string) $request->integer('product_id'),
            );

            if (! $product || $product->id !== $request->integer('product_id')) {
                return $this->notFoundResponse('Produk tidak ditemukan', 'product.not_found');
            }

            $favorite = ProductFavorite::query()->firstOrCreate([
                'user_id' => $user->id,
                'product_id' => $product->id,
            ]);

            $data = ['product_id' => $product->id, 'is_favorited' => true];

            return $favorite->wasRecentlyCreated
                ? $this->createdResponse($data, 'Produk ditambahkan ke favorit')
                : $this->successResponse($data, 'Produk sudah ada di favorit');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menambahkan produk ke favorit', $e);
        }
    }

    public function destroy(Request $request, int $productId): JsonResponse
    {
        try {
            ProductFavorite::query()
                ->where('user_id', $request->user()->id)
                ->where('product_id', $productId)
                ->delete();

            return $this->successResponse(
                ['product_id' => $productId, 'is_favorited' => false],
                'Produk dihapus dari favorit',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghapus produk dari favorit', $e);
        }
    }
}
