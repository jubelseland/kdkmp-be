<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Loan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Loan\IndexLoanTypeRequest;
use App\Http\Resources\Loan\LoanTypeResource;
use App\Repositories\Contracts\LoanRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoanTypeController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly LoanRepositoryInterface $loanRepository,
    ) {}

    public function index(IndexLoanTypeRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $filters = $request->filters();

            $loanTypes = $this->loanRepository->paginateTypes(
                (int) $member->cooperative_id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'loan_types' => LoanTypeResource::collection($loanTypes),
                ],
                $loanTypes,
                'Daftar jenis pinjaman berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar jenis pinjaman', $e);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $loanType = $this->loanRepository->findType((int) $member->cooperative_id, $id);

            if (! $loanType) {
                return $this->notFoundResponse('Jenis pinjaman tidak ditemukan', 'loan.type_not_found');
            }

            return $this->resourceResponse(
                new LoanTypeResource($loanType),
                'Detail jenis pinjaman berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail jenis pinjaman', $e);
        }
    }
}
