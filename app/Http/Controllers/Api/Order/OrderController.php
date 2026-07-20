<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Order;

use App\Exceptions\OrderOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\CalculateShippingRequest;
use App\Http\Requests\Order\CancelOrderRequest;
use App\Http\Requests\Order\CheckoutRequest;
use App\Http\Requests\Order\IndexOrderRequest;
use App\Http\Resources\Order\OrderListResource;
use App\Http\Resources\Order\OrderShowResource;
use App\Models\Cart;
use App\Models\MemberAddress;
use App\Models\Order;
use App\Models\Product;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Services\DeliveryFeeCalculator;
use App\Services\OrderCheckoutService;
use App\Services\ProductFifoStockService;
use App\Support\PaymentGatewayApiHelper;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OrderController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected OrderRepositoryInterface $orderRepository,
        protected OrderCheckoutService $checkoutService,
    ) {}

    /**
     * Checkout - Create order from cart
     */
    public function checkout(CheckoutRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $result = $this->checkoutService->checkout($request, $member);

            $responseData = (new OrderShowResource($result['order'], detailed: false))->resolve();

            $paymentPayload = PaymentGatewayApiHelper::paymentPayload($result['gateway_session']);
            if ($paymentPayload) {
                $responseData['payment'] = $paymentPayload;
            }

            $message = $result['gateway_session']
                ? 'Pesanan berhasil dibuat. Silakan transfer ke nomor Virtual Account berikut.'
                : 'Pesanan berhasil dibuat';

            return $this->createdResponse($responseData, $message);
        } catch (OrderOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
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
            $member = $request->attributes->get('member');
            $filters = $request->filters();

            $orders = $this->orderRepository->getPaginatedByMember(
                (int) $member->id,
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
            $member = $request->attributes->get('member');

            $order = $this->orderRepository->findByIdAndMember((int) $id, (int) $member->id);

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
            $member = $request->attributes->get('member');

            $order = Order::where('member_id', $member->id)
                ->find($id);

            if (! $order) {
                return $this->notFoundResponse('Pesanan tidak ditemukan', 'order.not_found');
            }

            if (! in_array($order->status, ['pending', 'confirmed'])) {
                return $this->errorResponse('Pesanan tidak dapat dibatalkan karena sudah diproses', 422, null, 'order.cannot_cancel');
            }

            DB::beginTransaction();

            $fifo = app(ProductFifoStockService::class);

            foreach ($order->orderDetails as $detail) {
                $product = Product::query()->whereKey($detail->product_id)->lockForUpdate()->first();
                if (! $product) {
                    continue;
                }

                $restoreBaseQty = (int) $detail->quantity * max(1, (int) ($detail->conversion_factor ?? 1));
                $product->increment('stock_quantity', $restoreBaseQty);
                $costPerTransactionUnit = (float) ($detail->cost_price ?? $product->purchase_price ?? 0);
                $factor = max(1, (int) ($detail->conversion_factor ?? 1));
                $fifo->restoreAfterSale($product, $restoreBaseQty, $costPerTransactionUnit / $factor);
            }

            $this->orderRepository->cancel($order, $request->cancellation_reason ?? 'Dibatalkan oleh anggota');

            DB::commit();

            return $this->successResponse([
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => 'cancelled',
                'cancellation_reason' => $request->cancellation_reason ?? 'Dibatalkan oleh anggota',
            ], 'Pesanan berhasil dibatalkan');
        } catch (\Throwable $e) {
            DB::rollBack();

            return $this->serverErrorResponse('Gagal membatalkan pesanan', $e);
        }
    }

    /**
     * Confirm delivery (mark as completed by member)
     */
    public function confirmDelivery(Request $request, string $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $order = Order::where('member_id', $member->id)
                ->find($id);

            if (! $order) {
                return $this->notFoundResponse('Pesanan tidak ditemukan', 'order.not_found');
            }

            if (! in_array($order->status, ['on_delivery', 'delivered'])) {
                return $this->errorResponse('Pesanan hanya dapat dikonfirmasi saat status on_delivery atau delivered', 422, null, 'order.cannot_confirm_delivery');
            }

            $this->orderRepository->confirmDelivery($order);

            return $this->successResponse([
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => 'completed',
                'completed_date' => now()->format('Y-m-d'),
            ], 'Pesanan telah berhasil dikonfirmasi sebagai selesai oleh anggota');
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
            $member = $request->attributes->get('member');

            $destinationLat = null;
            $destinationLon = null;

            if ($request->has('delivery_address_id')) {
                $deliveryAddress = MemberAddress::where('id', $request->delivery_address_id)
                    ->where('member_id', $member->id)
                    ->first();

                if (! $deliveryAddress) {
                    return $this->notFoundResponse('Alamat pengiriman tidak ditemukan', 'order.delivery_address_not_found');
                }

                if (empty($deliveryAddress->latitude) || empty($deliveryAddress->longitude)) {
                    return $this->errorResponse('Koordinat alamat pengiriman belum diatur. Silakan update alamat dengan koordinat GPS.', 422, null, 'order.address_coordinates_missing');
                }

                $destinationLat = (float) $deliveryAddress->latitude;
                $destinationLon = (float) $deliveryAddress->longitude;
            } else {
                $destinationLat = (float) $request->destination_latitude;
                $destinationLon = (float) $request->destination_longitude;
            }

            $totalWeight = 0;

            if ($request->has('total_weight')) {
                $totalWeight = (float) $request->total_weight;
            } elseif ($request->has('delivery_address_id')) {
                if ($request->has('cart_item_ids') && ! empty($request->cart_item_ids)) {
                    $cartItems = Cart::whereIn('id', $request->cart_item_ids)
                        ->where('member_id', $member->id)
                        ->with(['product', 'productUnit'])
                        ->get();

                    $totalWeight = $cartItems->sum(function ($item) {
                        $factor = max(1, (int) ($item->productUnit?->conversion_factor ?? 1));

                        return ($item->product->weight ?? 0) * ((int) $item->quantity * $factor);
                    });
                } else {
                    $cartItems = Cart::where('member_id', $member->id)
                        ->with(['product', 'productUnit'])
                        ->get();

                    $totalWeight = $cartItems->sum(function ($item) {
                        $factor = max(1, (int) ($item->productUnit?->conversion_factor ?? 1));

                        return ($item->product->weight ?? 0) * ((int) $item->quantity * $factor);
                    });
                }
            }

            $feeCalculator = new DeliveryFeeCalculator;
            $feeResult = $feeCalculator->calculate(
                $request->store_id,
                $destinationLat,
                $destinationLon,
                $totalWeight
            );

            return $this->successResponse([
                'distance' => $feeResult['distance'],
                'base_fee' => $feeResult['base_fee'],
                'weight_fee' => $feeResult['weight_fee'],
                'total_fee' => $feeResult['total_fee'],
                'breakdown' => $feeResult['breakdown'],
                'formatted' => [
                    'distance' => number_format($feeResult['distance'], 2, ',', '.').' km',
                    'base_fee' => 'Rp '.number_format($feeResult['base_fee'], 0, ',', '.'),
                    'weight_fee' => 'Rp '.number_format($feeResult['weight_fee'], 0, ',', '.'),
                    'total_fee' => 'Rp '.number_format($feeResult['total_fee'], 0, ',', '.'),
                ],
            ], 'Perhitungan ongkir berhasil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghitung ongkir', $e);
        }
    }
}
