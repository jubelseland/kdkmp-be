<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\LoanSchedule;
use App\Models\LoanPayment;
use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class LoanPaymentController extends Controller
{
  /**
   * List loan payments for a specific loan
   */
  public function index(Request $request, $loanId): JsonResponse
  {
    $user = $request->user();

    // Get loan and verify ownership
    $loan = Loan::with(['member', 'loanType'])
      ->where('id', $loanId)
      ->where('member_id', $user->member->id)
      ->where('cooperative_id', $user->cooperative_id)
      ->first();

    if (!$loan) {
      return response()->json([
        'success' => false,
        'message' => 'Pinjaman tidak ditemukan'
      ], 404);
    }

    // Get payments with pagination
    $perPage = $request->get('per_page', 15);
    $payments = LoanPayment::with(['paymentMethod', 'loanSchedule', 'processedBy'])
      ->where('loan_id', $loanId)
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
        'created_at' => $payment->created_at,
        'updated_at' => $payment->updated_at,
      ];
    });

    return response()->json([
      'success' => true,
      'message' => 'Daftar pembayaran pinjaman berhasil diambil',
      'data' => [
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
        'pagination' => [
          'current_page' => $payments->currentPage(),
          'last_page' => $payments->lastPage(),
          'per_page' => $payments->perPage(),
          'total' => $payments->total(),
          'from' => $payments->firstItem(),
          'to' => $payments->lastItem(),
        ],
      ],
    ]);
  }

  /**
   * Get detail of a specific loan payment
   */
  public function show(Request $request, $loanId, $paymentId): JsonResponse
  {
    $user = $request->user();

    // Get loan and verify ownership
    $loan = Loan::with(['member', 'loanType'])
      ->where('id', $loanId)
      ->where('member_id', $user->member->id)
      ->where('cooperative_id', $user->cooperative_id)
      ->first();

    if (!$loan) {
      return response()->json([
        'success' => false,
        'message' => 'Pinjaman tidak ditemukan'
      ], 404);
    }

    // Get payment
    $payment = LoanPayment::with(['paymentMethod', 'loanSchedule', 'processedBy'])
      ->where('loan_id', $loanId)
      ->where('id', $paymentId)
      ->first();

    if (!$payment) {
      return response()->json([
        'success' => false,
        'message' => 'Pembayaran pinjaman tidak ditemukan'
      ], 404);
    }

    return response()->json([
      'success' => true,
      'message' => 'Detail pembayaran pinjaman berhasil diambil',
      'data' => [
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
          'created_at' => $payment->created_at,
          'updated_at' => $payment->updated_at,
        ],
      ],
    ]);
  }

  /**
   * Create a new loan payment
   */
  public function store(Request $request, $loanId): JsonResponse
  {
    $user = $request->user();

    // Get loan and verify ownership
    $loan = Loan::with(['member', 'loanType'])
      ->where('id', $loanId)
      ->where('member_id', $user->member->id)
      ->where('cooperative_id', $user->cooperative_id)
      ->first();

    if (!$loan) {
      return response()->json([
        'success' => false,
        'message' => 'Pinjaman tidak ditemukan'
      ], 404);
    }

    // Validate loan status
    if (!in_array($loan->status, ['approved', 'active'])) {
      return response()->json([
        'success' => false,
        'message' => 'Pinjaman belum dapat dibayar. Status pinjaman harus approved atau active.'
      ], 422);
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

    if (!$schedule) {
      return response()->json([
        'success' => false,
        'message' => 'Jadwal angsuran tidak ditemukan untuk pinjaman ini'
      ], 404);
    }

    // Check if schedule is already fully paid
    if ($schedule->status === 'paid') {
      return response()->json([
        'success' => false,
        'message' => 'Jadwal angsuran ini sudah lunas'
      ], 422);
    }

    // Validate payment amount - must be exact (no partial payment)
    if ($request->amount != $schedule->total_amount) {
      return response()->json([
        'success' => false,
        'message' => 'Jumlah pembayaran harus sesuai dengan total angsuran. Partial payment tidak didukung.'
      ], 422);
    }

    // Handle file upload
    $transferProofPath = null;
    if ($request->hasFile('transfer_proof')) {
      $file = $request->file('transfer_proof');
      $transferProofPath = $file->store('loan-payments/' . $loan->id, 'public');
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

    return response()->json([
      'success' => true,
      'message' => 'Pembayaran angsuran berhasil dibuat. Menunggu konfirmasi admin.',
      'data' => [
        'payment' => [
          'id' => $payment->id,
          'reference_number' => $payment->reference_number,
          'amount' => (float) $payment->amount,
          'status' => $payment->status,
          'payment_date' => $payment->payment_date,
          'created_at' => $payment->created_at,
        ],
        'schedule' => [
          'id' => $schedule->id,
          'installment_number' => $schedule->installment_number,
          'due_date' => $schedule->due_date,
          'total_amount' => (float) $schedule->total_amount,
          'remaining_amount' => (float) $schedule->remaining_amount,
          'status' => $schedule->status,
        ],
      ],
    ]);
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
