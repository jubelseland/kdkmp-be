<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Loan;

use App\Exceptions\LoanOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Loan\EstimateLoanRequest;
use App\Http\Requests\Loan\IndexLoanRequest;
use App\Http\Requests\Loan\StoreLoanRequest;
use App\Http\Requests\Loan\UpdateLoanRequest;
use App\Http\Resources\Loan\LoanDetailResource;
use App\Http\Resources\Loan\LoanListResource;
use App\Repositories\Contracts\LoanRepositoryInterface;
use App\Services\LoanApplicationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoanController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly LoanRepositoryInterface $loanRepository,
        private readonly LoanApplicationService $loanApplicationService,
    ) {}

    public function index(IndexLoanRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $filters = $request->filters();

            $loans = $this->loanRepository->getPaginatedByMember(
                (int) $member->id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'loans' => LoanListResource::collection($loans),
                ],
                $loans,
                'Daftar pengajuan pinjaman berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar pengajuan pinjaman', $e);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $loan = $this->loanRepository->findByIdAndMember($id, (int) $member->id, (int) $member->cooperative_id);

            if (! $loan) {
                return $this->notFoundResponse('Pengajuan pinjaman tidak ditemukan', 'loan.not_found');
            }

            return $this->resourceResponse(
                new LoanDetailResource($loan),
                'Detail pengajuan pinjaman berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail pengajuan pinjaman', $e);
        }
    }

    public function store(StoreLoanRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $loan = $this->loanApplicationService->store($member, [
                ...$request->validated(),
                'collateral_file' => $request->file('collateral_file'),
            ]);

            return $this->createdResponse(
                new LoanListResource($loan),
                'Pengajuan pinjaman berhasil dibuat',
            );
        } catch (LoanOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membuat pengajuan pinjaman', $e);
        }
    }

    public function update(UpdateLoanRequest $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $data = $this->loanApplicationService->update($member, $id, [
                ...$request->validated(),
                'collateral_file' => $request->file('collateral_file'),
            ]);

            return $this->successResponse($data, 'Pengajuan pinjaman berhasil diperbarui');
        } catch (LoanOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal memperbarui pengajuan pinjaman', $e);
        }
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $data = $this->loanApplicationService->cancel($member, $id);

            return $this->successResponse($data, 'Pengajuan pinjaman berhasil dibatalkan');
        } catch (LoanOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membatalkan pengajuan pinjaman', $e);
        }
    }

    public function estimate(EstimateLoanRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $data = $this->loanApplicationService->estimate($member, $request->validated());

            return $this->successResponse($data, 'Estimasi pinjaman berhasil dihitung');
        } catch (LoanOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghitung estimasi pinjaman', $e);
        }
    }
}
