<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Saving;

use App\Exceptions\SavingOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Saving\IndexSavingWithdrawalRequest;
use App\Http\Requests\Saving\WithdrawalRequest;
use App\Http\Resources\Saving\SavingWithdrawalCreatedResource;
use App\Http\Resources\Saving\SavingWithdrawalDetailResource;
use App\Http\Resources\Saving\SavingWithdrawalListResource;
use App\Repositories\Contracts\SavingRepositoryInterface;
use App\Services\SavingWithdrawalService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SavingWithdrawalController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected SavingWithdrawalService $withdrawalService,
        protected SavingRepositoryInterface $savingRepository,
    ) {}

    public function index(IndexSavingWithdrawalRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $filters = $request->filters();

            $withdrawals = $this->savingRepository->getPaginatedWithdrawals(
                (int) $member->id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'withdrawals' => SavingWithdrawalListResource::collection($withdrawals),
                ],
                $withdrawals,
                'Daftar permintaan penarikan berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar permintaan penarikan', $e);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $withdrawal = $this->savingRepository->findWithdrawalByIdAndMember(
                $id,
                (int) $member->id,
            );

            if (! $withdrawal) {
                return $this->notFoundResponse('Permintaan penarikan tidak ditemukan', 'saving.withdrawal_not_found');
            }

            return $this->successResponse(
                new SavingWithdrawalDetailResource($withdrawal),
                'Detail permintaan penarikan berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail permintaan penarikan', $e);
        }
    }

    public function store(WithdrawalRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $withdrawal = $this->withdrawalService->create($member, $request->validated());

            return $this->createdResponse(
                new SavingWithdrawalCreatedResource($withdrawal),
                'Permintaan penarikan berhasil dibuat',
            );
        } catch (SavingOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, null, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membuat permintaan penarikan', $e);
        }
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $withdrawal = $this->withdrawalService->cancel($member, $id);

            return $this->successResponse([
                'id' => $withdrawal->id,
                'status' => $withdrawal->status,
            ], 'Permintaan penarikan berhasil dibatalkan');
        } catch (SavingOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, null, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membatalkan permintaan penarikan', $e);
        }
    }
}
