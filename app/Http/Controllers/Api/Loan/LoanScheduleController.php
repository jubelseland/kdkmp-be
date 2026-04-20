<?php

namespace App\Http\Controllers\Api\Loan;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoanScheduleController extends Controller
{
    use ApiResponse;

    /**
     * List loan schedules for a specific loan
     */
    public function index(Request $request, $loanId): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            // Get loan and verify ownership
            $loan = $member->loans()
                ->with(['member', 'loanType'])
                ->where('id', $loanId)
                ->where('cooperative_id', $user->cooperative_id)
                ->first();

            if (! $loan) {
                return $this->notFoundResponse('Pinjaman tidak ditemukan');
            }

            // Get schedules with pagination
            $perPage = $request->get('per_page', 15);
            $schedules = $loan->loanSchedules()
                ->orderBy('installment_number', 'asc')
                ->paginate($perPage);

            // Format response
            $formattedSchedules = $schedules->map(function ($schedule) {
                return [
                    'id' => $schedule->id,
                    'installment_number' => $schedule->installment_number,
                    'due_date' => $schedule->due_date?->format('Y-m-d'),
                    'principal_amount' => (float) $schedule->principal_amount,
                    'interest_amount' => (float) $schedule->interest_amount,
                    'total_amount' => (float) $schedule->total_amount,
                    'status' => $schedule->status,
                    'paid_amount' => (float) $schedule->paid_amount,
                    'remaining_amount' => (float) $schedule->remaining_amount,
                    'paid_at' => $schedule->paid_at?->toISOString(),
                    'created_at' => $schedule->created_at?->toISOString(),
                    'updated_at' => $schedule->updated_at?->toISOString(),
                ];
            });

            return $this->successResponse(
                [
                    'loan' => [
                        'id' => $loan->id,
                        'loan_number' => $loan->loan_number,
                        'amount' => (float) $loan->amount,
                        'term_months' => $loan->term_months,
                        'status' => $loan->status,
                        'member' => [
                            'id' => $loan->member->id,
                            'name' => $loan->member->user->name,
                            'member_number' => $loan->member->member_number,
                        ],
                        'loan_type' => [
                            'id' => $loan->loanType->id,
                            'name' => $loan->loanType->name,
                            'code' => $loan->loanType->code,
                        ],
                    ],
                    'schedules' => $formattedSchedules,
                ],
                'Daftar jadwal angsuran berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($schedules),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar jadwal angsuran', $e);
        }
    }

    /**
     * Get detail of a specific loan schedule
     */
    public function show(Request $request, $loanId, $scheduleId): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            // Get loan and verify ownership
            $loan = $member->loans()
                ->with(['member', 'loanType'])
                ->where('id', $loanId)
                ->where('cooperative_id', $user->cooperative_id)
                ->first();

            if (! $loan) {
                return $this->notFoundResponse('Pinjaman tidak ditemukan');
            }

            // Get schedule
            $schedule = $loan->loanSchedules()
                ->where('id', $scheduleId)
                ->first();

            if (! $schedule) {
                return $this->notFoundResponse('Jadwal angsuran tidak ditemukan');
            }

            // Get related payments for this schedule
            $payments = $schedule->loanPayments()->orderBy('created_at', 'desc')->get();

            $formattedPayments = $payments->map(function ($payment) {
                return [
                    'id' => $payment->id,
                    'payment_number' => $payment->payment_number,
                    'amount' => (float) $payment->amount,
                    'payment_method' => [
                        'id' => $payment->paymentMethod->id,
                        'name' => $payment->paymentMethod->name,
                    ],
                    'transfer_proof' => $payment->transfer_proof,
                    'confirmation_status' => $payment->confirmation_status,
                    'description' => $payment->description,
                    'payment_date' => $payment->payment_date?->format('Y-m-d'),
                    'processed_by' => $payment->processedBy ? [
                        'id' => $payment->processedBy->id,
                        'name' => $payment->processedBy->name,
                    ] : null,
                    'processed_at' => $payment->processed_at?->toISOString(),
                    'created_at' => $payment->created_at?->toISOString(),
                    'updated_at' => $payment->updated_at?->toISOString(),
                ];
            });

            return $this->successResponse([
                'loan' => [
                    'id' => $loan->id,
                    'loan_number' => $loan->loan_number,
                    'amount' => (float) $loan->amount,
                    'term_months' => $loan->term_months,
                    'status' => $loan->status,
                ],
                'schedule' => [
                    'id' => $schedule->id,
                    'installment_number' => $schedule->installment_number,
                    'due_date' => $schedule->due_date?->format('Y-m-d'),
                    'principal_amount' => (float) $schedule->principal_amount,
                    'interest_amount' => (float) $schedule->interest_amount,
                    'total_amount' => (float) $schedule->total_amount,
                    'status' => $schedule->status,
                    'paid_amount' => (float) $schedule->paid_amount,
                    'remaining_amount' => (float) $schedule->remaining_amount,
                    'paid_at' => $schedule->paid_at?->toISOString(),
                    'created_at' => $schedule->created_at?->toISOString(),
                    'updated_at' => $schedule->updated_at?->toISOString(),
                ],
                'payments' => $formattedPayments,
            ], 'Detail jadwal angsuran berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail jadwal angsuran', $e);
        }
    }
}
