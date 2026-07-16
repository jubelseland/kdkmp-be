<?php

namespace App\Http\Controllers\Api\Loan;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\LoanSchedule;
use App\Support\PaymentGatewayApiHelper;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoanPaymentController extends Controller
{
    use ApiResponse;

    /**
     * List loan payments for a specific loan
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

            // Get payments with pagination
            $perPage = $request->get('per_page', 15);
            $payments = $loan->loanPayments()
                ->with(['paymentMethod', 'loanSchedule', 'processedBy'])
                ->orderBy('created_at', 'desc')
                ->paginate($perPage);

            // Format response
            $formattedPayments = $payments->map(function ($payment) {
                return [
                    'id' => $payment->id,
                    'reference_number' => $payment->reference_number,
                    'amount' => (float) $payment->amount,
                    'payment_method' => [
                        'id' => $payment->paymentMethod->id,
                        'name' => $payment->paymentMethod->name,
                    ],
                    'transfer_proof' => $payment->transfer_proof,
                    'status' => $payment->status,
                    'payment_date' => $payment->payment_date,
                    'schedule' => $payment->loanSchedule ? [
                        'id' => $payment->loanSchedule->id,
                        'installment_number' => $payment->loanSchedule->installment_number,
                        'due_date' => $payment->loanSchedule->due_date,
                        'total_amount' => (float) $payment->loanSchedule->total_amount,
                    ] : null,
                    'processed_by' => $payment->processedBy ? [
                        'id' => $payment->processedBy->id,
                        'name' => $payment->processedBy->name,
                    ] : null,
                    'processed_at' => $payment->processed_at,
                    'created_at' => $payment->created_at?->toISOString(),
                    'updated_at' => $payment->updated_at?->toISOString(),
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
                    'payments' => $formattedPayments,
                ],
                'Daftar pembayaran pinjaman berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($payments),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar pembayaran pinjaman', $e);
        }
    }

    /**
     * Get detail of a specific loan payment
     */
    public function show(Request $request, $loanId, $paymentId): JsonResponse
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

            // Get payment
            $payment = $loan->loanPayments()
                ->with(['paymentMethod', 'loanSchedule', 'processedBy'])
                ->where('id', $paymentId)
                ->first();

            if (! $payment) {
                return $this->notFoundResponse('Pembayaran pinjaman tidak ditemukan');
            }

            return $this->successResponse([
                'loan' => [
                    'id' => $loan->id,
                    'loan_number' => $loan->loan_number,
                    'amount' => (float) $loan->amount,
                    'term_months' => $loan->term_months,
                    'status' => $loan->status,
                ],
                'payment' => [
                    'id' => $payment->id,
                    'reference_number' => $payment->reference_number,
                    'amount' => (float) $payment->amount,
                    'payment_method' => [
                        'id' => $payment->paymentMethod->id,
                        'name' => $payment->paymentMethod->name,
                        'type' => $payment->paymentMethod->type,
                        'description' => $payment->paymentMethod->description,
                    ],
                    'transfer_proof' => $payment->transfer_proof,
                    'status' => $payment->status,
                    'payment_date' => $payment->payment_date,
                    'schedule' => $payment->loanSchedule ? [
                        'id' => $payment->loanSchedule->id,
                        'installment_number' => $payment->loanSchedule->installment_number,
                        'due_date' => $payment->loanSchedule->due_date,
                        'principal_amount' => (float) $payment->loanSchedule->principal_amount,
                        'interest_amount' => (float) $payment->loanSchedule->interest_amount,
                        'total_amount' => (float) $payment->loanSchedule->total_amount,
                        'status' => $payment->loanSchedule->status,
                    ] : null,
                    'processed_by' => $payment->processedBy ? [
                        'id' => $payment->processedBy->id,
                        'name' => $payment->processedBy->name,
                    ] : null,
                    'processed_at' => $payment->processed_at,
                    'created_at' => $payment->created_at?->toISOString(),
                    'updated_at' => $payment->updated_at?->toISOString(),
                ],
            ], 'Detail pembayaran pinjaman berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail pembayaran pinjaman', $e);
        }
    }

    /**
     * Create a new loan payment
     */
    public function store(Request $request, $loanId): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            // Get loan and verify ownership
            $loan = Loan::with(['member', 'loanType'])
                ->where('id', $loanId)
                ->where('member_id', $member->id)
                ->where('cooperative_id', $user->cooperative_id)
                ->first();

            if (! $loan) {
                return $this->notFoundResponse('Pinjaman tidak ditemukan');
            }

            // Validate loan status
            if (! in_array($loan->status, ['approved', 'active'])) {
                return $this->errorResponse('Pinjaman belum dapat dibayar. Status pinjaman harus approved atau active.', 422);
            }

            // Validate request
            $request->validate([
                'schedule_id' => 'required|exists:loan_schedules,id',
                'amount' => 'required|numeric|min:1',
                'payment_method_id' => 'required|exists:payment_methods,id',
                'transfer_proof' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
                'payment_date' => 'nullable|date',
            ]);

            // Verify schedule belongs to this loan
            $schedule = LoanSchedule::where('loan_id', $loanId)
                ->where('id', $request->schedule_id)
                ->first();

            if (! $schedule) {
                return $this->notFoundResponse('Jadwal angsuran tidak ditemukan untuk pinjaman ini');
            }

            // Check if schedule is already fully paid
            if ($schedule->status === 'paid') {
                return $this->errorResponse('Jadwal angsuran ini sudah lunas', 422);
            }

            // Validate payment amount - must be exact (no partial payment)
            if ($request->amount != $schedule->total_amount) {
                return $this->errorResponse('Jumlah pembayaran harus sesuai dengan total angsuran. Partial payment tidak didukung.', 422);
            }

            // Handle file upload
            $transferProofPath = null;
            if ($request->hasFile('transfer_proof')) {
                $file = $request->file('transfer_proof');
                $transferProofPath = $file->store('loan-payments/'.$loan->id, 's3');
            }

            // Generate payment number
            $paymentNumber = $this->generatePaymentNumber($loan);

            // Create payment
            $payment = LoanPayment::create([
                'cooperative_id' => $user->cooperative_id,
                'reference_number' => $paymentNumber,
                'loan_id' => $loanId,
                'loan_schedule_id' => $request->schedule_id,
                'payment_method_id' => $request->payment_method_id,
                'amount' => $request->amount,
                'principal_payment' => 0, // Will be calculated when confirmed
                'interest_payment' => 0, // Will be calculated when confirmed
                'late_fee_payment' => 0, // Will be calculated when confirmed
                'transfer_proof' => $transferProofPath,
                'payment_date' => $request->payment_date ?? now()->toDateString(),
                'status' => 'pending',
                'notes' => null,
                'processed_by' => null,
                'processed_at' => null,
            ]);

            $paymentMethod = PaymentGatewayApiHelper::resolvePaymentMethod($request, (int) $user->cooperative_id);
            $gatewaySession = PaymentGatewayApiHelper::initiateIfAutomatic(
                $paymentMethod,
                $payment,
                $member,
                (float) $request->amount,
                'Pembayaran cicilan '.$payment->reference_number,
            );

            $responseData = [
                'payment' => [
                    'id' => $payment->id,
                    'reference_number' => $payment->reference_number,
                    'amount' => (float) $payment->amount,
                    'status' => $payment->status,
                    'payment_date' => $payment->payment_date,
                    'created_at' => $payment->created_at?->toISOString(),
                ],
                'schedule' => [
                    'id' => $schedule->id,
                    'installment_number' => $schedule->installment_number,
                    'due_date' => $schedule->due_date,
                    'total_amount' => (float) $schedule->total_amount,
                    'remaining_amount' => (float) $schedule->remaining_amount,
                    'status' => $schedule->status,
                ],
            ];

            $paymentPayload = PaymentGatewayApiHelper::paymentPayload($gatewaySession);
            if ($paymentPayload) {
                $responseData['payment_instruction'] = $paymentPayload;
            }

            $message = $gatewaySession
                ? 'Pembayaran angsuran berhasil dibuat. Silakan transfer ke nomor Virtual Account berikut.'
                : 'Pembayaran angsuran berhasil dibuat. Menunggu konfirmasi admin.';

            return $this->createdResponse($responseData, $message);
        } catch (\RuntimeException $e) {
            return $this->errorResponse($e->getMessage(), 422);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membuat pembayaran angsuran', $e);
        }
    }

    /**
     * Generate reference number for payment
     */
    private function generatePaymentNumber($loan): string
    {
        $today = now();
        $dateString = $today->format('Ymd');

        // Generate random 4-character suffix
        $randomSuffix = strtoupper(substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 4));

        return "PAY{$dateString}{$randomSuffix}";
    }
}
