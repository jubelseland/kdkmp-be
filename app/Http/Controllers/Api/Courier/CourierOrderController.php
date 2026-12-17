<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Courier;

use App\Exceptions\CourierOperationException;
use App\Http\Controllers\Api\Courier\Concerns\ResolvesAuthenticatedCourier;
use App\Http\Controllers\Controller;
use App\Http\Requests\Courier\IndexCourierOrderRequest;
use App\Http\Requests\Courier\UpdateDeliveryStatusRequest;
use App\Http\Resources\Courier\CourierOrderDetailResource;
use App\Http\Resources\Courier\CourierOrderResource;
use App\Http\Resources\Courier\DeliveryTrackingResource;
use App\Models\User;
use App\Repositories\Contracts\CourierRepositoryInterface;
use App\Services\CourierService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class CourierOrderController extends Controller
{
    use ApiResponse;
    use ResolvesAuthenticatedCourier;

    public function __construct(
        private readonly CourierRepositoryInterface $courierRepository,
        private readonly CourierService $courierService,
    ) {}

    public function getOrders(IndexCourierOrderRequest $request): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $filters = $request->filters();
            $orders = $this->courierRepository->getPaginatedOrdersByCourier(
                (int) $courier->id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'orders' => CourierOrderResource::collection($orders),
                ],
                $orders,
                'Daftar pesanan berhasil diambil',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil data pesanan', $e);
        }
    }

    public function getOrderDetail(string $id): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $order = $this->courierRepository->findOrderByIdAndCourier((int) $id, (int) $courier->id);

            if (! $order) {
                throw CourierOperationException::orderNotFound();
            }

            return $this->resourceResponse(
                new CourierOrderDetailResource($order),
                'Detail pesanan berhasil diambil',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail pesanan', $e);
        }
    }

    public function updateDeliveryStatus(UpdateDeliveryStatusRequest $request, string $id): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $order = $this->courierRepository->findOrderByIdAndCourier((int) $id, (int) $courier->id);

            if (! $order) {
                throw CourierOperationException::orderNotFound();
            }

            $tracking = $this->courierService->updateDeliveryStatus(
                $courier,
                $order,
                $request->validated(),
                $request->file('photo'),
            );

            $message = match ($request->validated('status')) {
                'picked_up' => 'Status berhasil diupdate: Paket telah diambil dari toko',
                'on_the_way' => 'Status berhasil diupdate: Sedang dalam perjalanan',
                'arrived' => 'Status berhasil diupdate: Sudah sampai di lokasi tujuan',
                'delivered' => 'Status berhasil diupdate: Paket telah diterima',
                'on_hold' => 'Status berhasil diupdate: Pengiriman ditunda sementara',
                default => 'Status pengiriman berhasil diupdate',
            };

            return $this->resourceResponse(new DeliveryTrackingResource($tracking), $message);
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengupdate status pengiriman', $e);
        }
    }

    public function assignCourier(int $orderId, int|string $courierUserId): JsonResponse
    {
        try {
            $requester = request()->user();

            if (! $requester instanceof User) {
                throw CourierOperationException::orderNotFound();
            }

            $this->courierService->notifyCourierNewOrder($requester, $orderId, (int) $courierUserId);

            return $this->successResponse(null, 'Courier assigned & notification sent');
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengirim notifikasi kurir', $e);
        }
    }
}
