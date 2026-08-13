<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Order;

use App\Exceptions\OrderOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\IndexCartRequest;
use App\Http\Requests\Order\StoreCartItemRequest;
use App\Http\Requests\Order\UpdateCartItemRequest;
use App\Http\Resources\Order\CartItemResource;
use App\Http\Resources\Order\CartStoreGroupResource;
use App\Services\CartService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly CartService $cartService,
    ) {}

    public function index(IndexCartRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $payload = $this->cartService->getGroupedCart($member, $request->filters());

            return $this->successResponse([
                'cart' => CartStoreGroupResource::collection(collect($payload['groups'])),
                'summary' => $payload['summary'],
            ], 'Keranjang berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil keranjang', $e);
        }
    }

    public function store(StoreCartItemRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $result = $this->cartService->addItem(
                $member,
                $request->integer('product_id'),
                $request->integer('quantity'),
                $request->integer('product_unit_id') ?: null,
            );

            return $this->createdResponse([
                'cart_item' => (new CartItemResource(
                    $result['cart'],
                    $result['effective_price'],
                    detailed: false,
                ))->resolve(),
            ], 'Produk berhasil ditambahkan ke keranjang');
        } catch (OrderOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menambahkan produk ke keranjang', $e);
        }
    }

    public function update(UpdateCartItemRequest $request, int $cart): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $result = $this->cartService->updateItem(
                $member,
                $cart,
                $request->integer('quantity'),
            );

            return $this->successResponse([
                'cart_item' => (new CartItemResource(
                    $result['cart'],
                    $result['effective_price'],
                    detailed: false,
                ))->resolve(),
            ], 'Jumlah item berhasil diupdate');
        } catch (OrderOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal update item keranjang', $e);
        }
    }

    public function destroy(Request $request, int $cart): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $this->cartService->removeItem($member, $cart);

            return $this->successResponse(null, 'Item berhasil dihapus dari keranjang');
        } catch (OrderOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghapus item dari keranjang', $e);
        }
    }
}
