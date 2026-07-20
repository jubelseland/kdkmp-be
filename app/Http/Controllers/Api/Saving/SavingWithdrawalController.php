<?php

namespace App\Http\Controllers\Api\Saving;

use App\Exceptions\SavingOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Saving\WithdrawalRequest;
use App\Http\Resources\Saving\SavingWithdrawalCreatedResource;
use App\Http\Resources\Saving\SavingWithdrawalDetailResource;
use App\Http\Resources\Saving\SavingWithdrawalListResource;
use App\Services\SavingWithdrawalService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SavingWithdrawalController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected SavingWithdrawalService $withdrawalService,
    ) {}

    /**
     * Get list of saving withdrawal requests
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $query = $member->savingWithdrawals()
                ->with([
                    'savingAccount.savingType',
                    'memberBankAccount',
                ])
                ->orderBy('created_at', 'desc');

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            $withdrawals = $query->paginate($request->get('per_page', 15));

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

    /**
     * Get saving withdrawal detail by ID
     */
    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $withdrawal = $member->savingWithdrawals()
                ->with([
                    'savingAccount.savingType',
                    'memberBankAccount',
                    'approvedBy',
                    'disbursedBy',
                ])
                ->find($id);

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

    /**
     * Create new saving withdrawal request
     */
    public function store(WithdrawalRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $withdrawal = $this->withdrawalService->create($request, $member);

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

    /**
     * Cancel saving withdrawal request
     */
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
