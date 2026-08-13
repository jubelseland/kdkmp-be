<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Courier;

use App\Exceptions\CourierOperationException;
use App\Http\Controllers\Api\Courier\Concerns\ResolvesAuthenticatedCourier;
use App\Http\Controllers\Controller;
use App\Http\Requests\Courier\AddBankAccountRequest;
use App\Http\Requests\Courier\UpdateBankAccountRequest;
use App\Http\Resources\Courier\CourierBankAccountResource;
use App\Repositories\Contracts\CourierRepositoryInterface;
use App\Services\CourierService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class CourierBankAccountController extends Controller
{
    use ApiResponse;
    use ResolvesAuthenticatedCourier;

    public function __construct(
        private readonly CourierRepositoryInterface $courierRepository,
        private readonly CourierService $courierService,
    ) {}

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
}
