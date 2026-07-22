<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Courier;

use App\Exceptions\CourierOperationException;
use App\Http\Controllers\Api\Courier\Concerns\ResolvesAuthenticatedCourier;
use App\Http\Controllers\Controller;
use App\Http\Requests\Courier\IndexCourierWalletTransactionRequest;
use App\Http\Requests\Courier\IndexCourierWithdrawalRequest;
use App\Http\Requests\Courier\RequestWithdrawalRequest;
use App\Http\Resources\Courier\CourierWalletResource;
use App\Http\Resources\Courier\CourierWalletTransactionResource;
use App\Http\Resources\Courier\CourierWithdrawalResource;
use App\Repositories\Contracts\CourierRepositoryInterface;
use App\Services\CourierService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class CourierWalletController extends Controller
{
    use ApiResponse;
    use ResolvesAuthenticatedCourier;

    public function __construct(
        private readonly CourierRepositoryInterface $courierRepository,
        private readonly CourierService $courierService,
    ) {}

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
}
