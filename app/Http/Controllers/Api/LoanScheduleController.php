<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\LoanSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class LoanScheduleController extends Controller
{
  /**
   * List loan schedules for a specific loan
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

    // Get schedules with pagination
    $perPage = $request->get('per_page', 15);
    $schedules = LoanSchedule::where('loan_id', $loanId)
      ->orderBy('installment_number', 'asc')
      ->paginate($perPage);

    // Format response
    $formattedSchedules = $schedules->map(function ($schedule) {
      return [
        'id' => $schedule->id,
        'installment_number' => $schedule->installment_number,
        'due_date' => $schedule->due_date,
        'principal_amount' => (float) $schedule->principal_amount,
        'interest_amount' => (float) $schedule->interest_amount,
        'total_amount' => (float) $schedule->total_amount,
        'status' => $schedule->status,
        'paid_amount' => (float) $schedule->paid_amount,
        'remaining_amount' => (float) $schedule->remaining_amount,
        'paid_at' => $schedule->paid_at,
        'created_at' => $schedule->created_at,
        'updated_at' => $schedule->updated_at,
      ];
    });

    return response()->json([
      'success' => true,
      'message' => 'Daftar jadwal angsuran berhasil diambil',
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
        'schedules' => $formattedSchedules,
        'pagination' => [
          'current_page' => $schedules->currentPage(),
          'last_page' => $schedules->lastPage(),
          'per_page' => $schedules->perPage(),
          'total' => $schedules->total(),
          'from' => $schedules->firstItem(),
          'to' => $schedules->lastItem(),
        ],
      ],
    ]);
  }

  /**
   * Get detail of a specific loan schedule
   */
  public function show(Request $request, $loanId, $scheduleId): JsonResponse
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

    // Get schedule
    $schedule = LoanSchedule::where('loan_id', $loanId)
      ->where('id', $scheduleId)
      ->first();

    if (!$schedule) {
      return response()->json([
        'success' => false,
        'message' => 'Jadwal angsuran tidak ditemukan'
      ], 404);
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
        'payment_date' => $payment->payment_date,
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
      'message' => 'Detail jadwal angsuran berhasil diambil',
      'data' => [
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
          'due_date' => $schedule->due_date,
          'principal_amount' => (float) $schedule->principal_amount,
          'interest_amount' => (float) $schedule->interest_amount,
          'total_amount' => (float) $schedule->total_amount,
          'status' => $schedule->status,
          'paid_amount' => (float) $schedule->paid_amount,
          'remaining_amount' => (float) $schedule->remaining_amount,
          'paid_at' => $schedule->paid_at,
          'created_at' => $schedule->created_at,
          'updated_at' => $schedule->updated_at,
        ],
        'payments' => $formattedPayments,
      ],
    ]);
  }
}
