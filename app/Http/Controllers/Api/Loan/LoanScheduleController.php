<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Loan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Loan\IndexLoanScheduleRequest;
use App\Http\Resources\Loan\LoanScheduleDetailResource;
use App\Http\Resources\Loan\LoanScheduleListResource;
use App\Http\Resources\Loan\LoanSummaryResource;
use App\Repositories\Contracts\LoanRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoanScheduleController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly LoanRepositoryInterface $loanRepository,
    ) {}

    public function index(IndexLoanScheduleRequest $request, int $loanId): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');
            $filters = $request->filters();

            $loan = $this->loanRepository->findOwnedLoan(
                $loanId,
                (int) $member->id,
                (int) $user->cooperative_id,
            );

            if (! $loan) {
                return $this->notFoundResponse('Pinjaman tidak ditemukan', 'loan.not_found');
            }

            $schedules = $this->loanRepository->paginateSchedules($loanId, $filters['per_page']);

            return $this->paginatedSuccessResponse(
                [
                    'loan' => new LoanSummaryResource($loan),
                    'schedules' => LoanScheduleListResource::collection($schedules),
                ],
                $schedules,
                'Daftar jadwal angsuran berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar jadwal angsuran', $e);
        }
    }

    public function show(Request $request, int $loanId, int $scheduleId): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            $loan = $this->loanRepository->findOwnedLoan(
                $loanId,
                (int) $member->id,
                (int) $user->cooperative_id,
            );

            if (! $loan) {
                return $this->notFoundResponse('Pinjaman tidak ditemukan', 'loan.not_found');
            }

            $schedule = $this->loanRepository->findSchedule($loanId, $scheduleId);

            if (! $schedule) {
                return $this->notFoundResponse('Jadwal angsuran tidak ditemukan', 'loan.schedule_not_found');
            }

            $payments = $this->loanRepository->getSchedulePayments($scheduleId);

            return $this->successResponse([
                'loan' => new LoanSummaryResource($loan, withMemberAndType: false),
                'schedule' => new LoanScheduleDetailResource($schedule),
                'payments' => LoanScheduleDetailResource::transformPayments($payments),
            ], 'Detail jadwal angsuran berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail jadwal angsuran', $e);
        }
    }
}
