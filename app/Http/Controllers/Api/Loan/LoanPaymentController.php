<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Loan;

use App\Exceptions\LoanOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Loan\IndexLoanPaymentRequest;
use App\Http\Requests\Loan\PayLoanRequest;
use App\Http\Resources\Loan\LoanPaymentDetailResource;
use App\Http\Resources\Loan\LoanPaymentListResource;
use App\Http\Resources\Loan\LoanSummaryResource;
use App\Repositories\Contracts\LoanRepositoryInterface;
use App\Services\LoanPaymentService;
use App\Support\PaymentGatewayApiHelper;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class LoanPaymentController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly LoanRepositoryInterface $loanRepository,
        private readonly LoanPaymentService $loanPaymentService,
    ) {}

    public function index(IndexLoanPaymentRequest $request, int $loanId): JsonResponse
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

            $payments = $this->loanRepository->paginatePayments($loanId, $filters['per_page']);

            return $this->paginatedSuccessResponse(
                [
                    'loan' => new LoanSummaryResource($loan),
                    'payments' => LoanPaymentListResource::collection($payments),
                ],
                $payments,
                'Daftar pembayaran pinjaman berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar pembayaran pinjaman', $e);
        }
    }

    public function show(Request $request, int $loanId, int $paymentId): JsonResponse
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

            $payment = $this->loanRepository->findPayment($loanId, $paymentId);

            if (! $payment) {
                return $this->notFoundResponse('Pembayaran pinjaman tidak ditemukan', 'loan.payment_not_found');
            }

            return $this->successResponse([
                'loan' => new LoanSummaryResource($loan, withMemberAndType: false),
                'payment' => new LoanPaymentDetailResource($payment),
            ], 'Detail pembayaran pinjaman berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail pembayaran pinjaman', $e);
        }
    }

    public function store(PayLoanRequest $request, int $loanId): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $result = $this->loanPaymentService->store($member, $request->user(), $loanId, [
                ...$request->validated(),
                'transfer_proof' => $request->file('transfer_proof'),
            ]);

            $payment = $result['payment'];
            $schedule = $result['schedule'];

            $responseData = [
                'payment' => [
                    'id' => $payment->id,
                    'reference_number' => $payment->reference_number,
                    'amount' => (float) $payment->amount,
                    'status' => $payment->status,
                    'payment_date' => $payment->payment_date?->format('Y-m-d'),
                    'created_at' => $payment->created_at?->toISOString(),
                ],
                'schedule' => [
                    'id' => $schedule->id,
                    'installment_number' => $schedule->installment_number,
                    'due_date' => $schedule->due_date?->format('Y-m-d'),
                    'total_amount' => (float) $schedule->total_amount,
                    'remaining_amount' => (float) $schedule->remaining_amount,
                    'status' => $schedule->status,
                ],
            ];

            $paymentPayload = PaymentGatewayApiHelper::paymentPayload($result['gateway_session']);
            if ($paymentPayload) {
                $responseData['payment_instruction'] = $paymentPayload;
            }

            $message = $result['gateway_session']
                ? 'Pembayaran angsuran berhasil dibuat. Silakan transfer ke nomor Virtual Account berikut.'
                : 'Pembayaran angsuran berhasil dibuat. Menunggu konfirmasi admin.';

            return $this->createdResponse($responseData, $message);
        } catch (LoanOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (RuntimeException $e) {
            return $this->errorResponse($e->getMessage(), 422, null, 'loan.operation_failed');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membuat pembayaran angsuran', $e);
        }
    }
}
