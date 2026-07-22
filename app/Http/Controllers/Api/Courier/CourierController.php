<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Courier;

use App\Exceptions\CourierOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Courier\AddBankAccountRequest;
use App\Http\Requests\Courier\IndexCourierEducationContentRequest;
use App\Http\Requests\Courier\IndexCourierOrderRequest;
use App\Http\Requests\Courier\IndexCourierWalletTransactionRequest;
use App\Http\Requests\Courier\IndexCourierWithdrawalRequest;
use App\Http\Requests\Courier\RequestWithdrawalRequest;
use App\Http\Requests\Courier\UpdateBankAccountRequest;
use App\Http\Requests\Courier\UpdateDeliveryStatusRequest;
use App\Http\Requests\Courier\UpdateFcmTokenRequest;
use App\Http\Resources\Courier\CourierBankAccountResource;
use App\Http\Resources\Courier\CourierEducationContentResource;
use App\Http\Resources\Courier\CourierOrderDetailResource;
use App\Http\Resources\Courier\CourierOrderResource;
use App\Http\Resources\Courier\CourierProfileResource;
use App\Http\Resources\Courier\CourierWalletResource;
use App\Http\Resources\Courier\CourierWalletTransactionResource;
use App\Http\Resources\Courier\CourierWithdrawalResource;
use App\Http\Resources\Courier\DeliveryTrackingResource;
use App\Models\Courier;
use App\Repositories\Contracts\CourierRepositoryInterface;
use App\Services\CourierService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class CourierController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly CourierRepositoryInterface $courierRepository,
        private readonly CourierService $courierService,
    ) {}

    public function profile(): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $courier->getOrCreateWallet();
            $courier->load('wallet');

            return $this->resourceResponse(
                new CourierProfileResource($courier),
                'Data profil berhasil diambil',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil data profil', $e);
        }
    }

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

    public function getWallet(): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $wallet = $courier->getOrCreateWallet();

            return $this->resourceResponse(
                new CourierWalletResource($wallet),
                'Data wallet berhasil diambil',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil data wallet', $e);
        }
    }

    public function getWalletTransactions(IndexCourierWalletTransactionRequest $request): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $wallet = $courier->getOrCreateWallet();
            $filters = $request->filters();
            $transactions = $this->courierRepository->getPaginatedWalletTransactions(
                $wallet,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'transactions' => CourierWalletTransactionResource::collection($transactions),
                ],
                $transactions,
                'Riwayat transaksi wallet berhasil diambil',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil riwayat transaksi wallet', $e);
        }
    }

    public function requestWithdrawal(RequestWithdrawalRequest $request): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $withdrawal = $this->courierService->requestWithdrawal($courier, $request->validated());

            return $this->resourceResponse(
                new CourierWithdrawalResource($withdrawal),
                'Permintaan penarikan berhasil dibuat',
                201,
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membuat permintaan penarikan', $e);
        }
    }

    public function getWithdrawals(IndexCourierWithdrawalRequest $request): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $filters = $request->filters();
            $withdrawals = $this->courierRepository->getPaginatedWithdrawalsByCourier(
                (int) $courier->id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'withdrawals' => CourierWithdrawalResource::collection($withdrawals),
                ],
                $withdrawals,
                'Riwayat penarikan berhasil diambil',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil riwayat penarikan', $e);
        }
    }

    public function getBankAccounts(): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $bankAccounts = $this->courierRepository->getBankAccountsByCourier((int) $courier->id);

            return $this->successResponse(
                [
                    'bank_accounts' => CourierBankAccountResource::collection($bankAccounts),
                ],
                'Data rekening bank berhasil diambil',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil data rekening bank', $e);
        }
    }

    public function addBankAccount(AddBankAccountRequest $request): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $bankAccount = $this->courierService->addBankAccount($courier, $request->validated());

            return $this->resourceResponse(
                new CourierBankAccountResource($bankAccount),
                'Rekening bank berhasil ditambahkan',
                201,
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menambahkan rekening bank', $e);
        }
    }

    public function updateBankAccount(UpdateBankAccountRequest $request, string $id): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $bankAccount = $this->courierRepository->findBankAccountByIdAndCourier((int) $id, (int) $courier->id);

            if (! $bankAccount) {
                throw CourierOperationException::bankAccountNotFound();
            }

            $updated = $this->courierService->updateBankAccount($courier, $bankAccount, $request->validated());

            return $this->resourceResponse(
                new CourierBankAccountResource($updated),
                'Rekening bank berhasil diperbarui',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal memperbarui rekening bank', $e);
        }
    }

    public function setPrimaryBankAccount(string $id): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $bankAccount = $this->courierRepository->findBankAccountByIdAndCourier((int) $id, (int) $courier->id);

            if (! $bankAccount) {
                throw CourierOperationException::bankAccountNotFound();
            }

            $this->courierService->setPrimaryBankAccount($bankAccount);

            return $this->successResponse(null, 'Rekening bank berhasil diatur sebagai utama');
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengatur rekening bank utama', $e);
        }
    }

    public function deleteBankAccount(string $id): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $bankAccount = $this->courierRepository->findBankAccountByIdAndCourier((int) $id, (int) $courier->id);

            if (! $bankAccount) {
                throw CourierOperationException::bankAccountNotFound();
            }

            $this->courierService->deleteBankAccount($courier, $bankAccount);

            return $this->successResponse(null, 'Rekening bank berhasil dihapus');
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghapus rekening bank', $e);
        }
    }

    public function getEducationContents(IndexCourierEducationContentRequest $request): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $filters = $request->filters();
            $contents = $this->courierRepository->getPaginatedEducationContents(
                (int) $courier->cooperative_id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'education_contents' => CourierEducationContentResource::collection($contents),
                ],
                $contents,
                'Daftar konten edukasi berhasil diambil',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar konten edukasi', $e);
        }
    }

    public function getEducationContentDetail(string $id): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $content = $this->courierRepository->findPublishedEducationContent(
                (int) $id,
                (int) $courier->cooperative_id,
            );

            if (! $content) {
                throw CourierOperationException::educationNotFound();
            }

            return $this->resourceResponse(
                new CourierEducationContentResource($content),
                'Detail konten edukasi berhasil diambil',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail konten edukasi', $e);
        }
    }

    public function toggleAvailability(): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $courier = $this->courierService->toggleAvailability($courier);
            $status = $courier->is_available ? 'online' : 'offline';
            $message = $courier->is_available
                ? 'Anda sekarang online dan dapat menerima orderan'
                : 'Anda sekarang offline dan tidak akan menerima orderan baru';

            return $this->successResponse(
                [
                    'is_available' => $courier->is_available,
                    'status' => $status,
                ],
                $message,
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengubah status ketersediaan', $e);
        }
    }

    public function getStatistics(): JsonResponse
    {
        try {
            $courier = $this->requireCourier();

            return $this->successResponse(
                $this->courierRepository->getCourierStatistics((int) $courier->id),
                'Statistik berhasil diambil',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil statistik', $e);
        }
    }

    public function updateFcmToken(UpdateFcmTokenRequest $request): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $this->courierService->updateFcmToken($courier, $request->validated());

            return $this->successResponse(null, 'FCM token updated for courier');
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengupdate FCM token', $e);
        }
    }

    public function assignCourier(int $orderId, int|string $courierUserId): JsonResponse
    {
        try {
            $this->courierService->notifyCourierNewOrder($orderId, (int) $courierUserId);

            return $this->successResponse(null, 'Courier assigned & notification sent');
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengirim notifikasi kurir', $e);
        }
    }

    private function requireCourier(): Courier
    {
        $user = Auth::user();
        $courier = $this->courierRepository->findByUserId((int) $user->id);

        if (! $courier) {
            throw CourierOperationException::courierNotFound();
        }

        return $courier;
    }
}
