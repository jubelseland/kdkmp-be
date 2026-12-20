<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Order;

use App\Exceptions\OrderOperationException;
use App\Exceptions\PaymentPinException;
use App\Exceptions\SavingOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\CalculateShippingRequest;
use App\Http\Requests\Order\CancelOrderRequest;
use App\Http\Requests\Order\CheckoutRequest;
use App\Http\Requests\Order\IndexOrderRequest;
use App\Http\Resources\Order\OrderListResource;
use App\Http\Resources\Order\OrderMutationResource;
use App\Http\Resources\Order\OrderShowResource;
use App\Http\Resources\Order\ShippingQuoteResource;
use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Services\OrderCheckoutService;
use App\Services\OrderLifecycleService;
use App\Support\PaymentGatewayApiHelper;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class OrderController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected OrderRepositoryInterface $orderRepository,
        protected OrderCheckoutService $checkoutService,
        protected OrderLifecycleService $lifecycleService,
    ) {}

    /**
     * Checkout - Create order from cart
     */
    public function checkout(CheckoutRequest $request): JsonResponse
    {
        try {
            $buyer = $request->user();
            $result = $this->checkoutService->checkout($buyer, [
                ...$request->validated(),
                'prescription_file' => $request->file('prescription_file'),
                'transfer_proof' => $request->file('transfer_proof'),
            ]);

            // Field di level atas = pesanan pertama; daftar lengkap ada di `orders`.
            $responseData = (new OrderShowResource($result['order'], detailed: false))->resolve();
            $responseData['total_payable'] = (float) $result['orders']->sum('total_amount');
            $responseData['orders'] = $result['orders']
                ->map(fn (Order $order): array => (new OrderShowResource($order, detailed: false))->resolve())
                ->all();

            $paymentPayload = PaymentGatewayApiHelper::paymentPayload($result['gateway_session']);
            if ($paymentPayload) {
                $responseData['payment'] = $paymentPayload;
            }

            $message = match (true) {
                $result['gateway_session'] !== null => 'Pesanan berhasil dibuat. Silakan transfer ke nomor Virtual Account berikut.',
                $result['order']->paymentMethod?->isSavingBalance() === true => 'Pesanan berhasil dibayar dengan saldo simpanan',
                default => 'Pesanan berhasil dibuat',
            };

            return $this->createdResponse($responseData, $message);
        } catch (OrderOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (PaymentPinException $e) {
            $extra = array_filter([
                'locked_until' => $e->lockedUntil?->toISOString(),
                'remaining_attempts' => $e->remainingAttempts,
            ], fn (mixed $value): bool => $value !== null);

            return $this->errorResponse($e->getMessage(), $e->statusCode, $extra === [] ? null : $extra, $e->errorCode);
        } catch (SavingOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, null, $e->errorCode);
        } catch (RuntimeException $e) {
            return $this->errorResponse($e->getMessage(), 422, null, 'order.operation_failed');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membuat pesanan', $e);
        }
    }

    /**
     * List orders for authenticated member
     */
    public function index(IndexOrderRequest $request): JsonResponse
    {
        try {
            $buyer = $request->user();
            $filters = $request->filters();

            $orders = $this->orderRepository->getPaginatedByBuyer(
                $buyer,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'orders' => OrderListResource::collection($orders),
                ],
                $orders,
                'Daftar pesanan berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar pesanan', $e);
        }
    }

    /**
     * Get order detail
     */
    public function show(Request $request, string $id): JsonResponse
    {
        try {
            $buyer = $request->user();

            $order = $this->orderRepository->findByIdAndBuyer((int) $id, $buyer);

            if (! $order) {
                return $this->notFoundResponse('Pesanan tidak ditemukan', 'order.not_found');
            }

            return $this->resourceResponse(new OrderShowResource($order), 'Detail pesanan berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail pesanan', $e);
        }
    }

    /**
     * Cancel order
     */
    public function cancel(CancelOrderRequest $request, string $id): JsonResponse
    {
        try {
            $buyer = $request->user();

            $order = $this->lifecycleService->cancelByMember(
                $buyer,
                (int) $id,
                $request->validated('cancellation_reason'),
            );

            return $this->resourceResponse(
                new OrderMutationResource($order),
                'Pesanan berhasil dibatalkan',
            );
        } catch (OrderOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membatalkan pesanan', $e);
        }
    }

    /**
     * Confirm delivery (mark as completed by member)
     */
    public function confirmDelivery(Request $request, string $id): JsonResponse
    {
        try {
            $buyer = $request->user();

            $order = $this->lifecycleService->confirmDeliveryByMember($buyer, (int) $id);

            return $this->resourceResponse(
                new OrderMutationResource($order),
                'Pesanan telah berhasil dikonfirmasi sebagai selesai oleh anggota',
            );
        } catch (OrderOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengonfirmasi pesanan', $e);
        }
    }

    /**
     * Calculate shipping fee (preview ongkir sebelum checkout)
     */
    public function calculateShipping(CalculateShippingRequest $request): JsonResponse
    {
        try {
            $buyer = $request->user();

            $quote = $this->lifecycleService->quoteShipping($buyer, $request->validated());

            return $this->resourceResponse(
                new ShippingQuoteResource($quote),
                'Perhitungan ongkir berhasil',
            );
        } catch (OrderOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghitung ongkir', $e);
        }
    }
}
