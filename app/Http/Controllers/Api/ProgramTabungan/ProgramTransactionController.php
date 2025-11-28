<?php

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Helpers\NumberGenerator;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProgramTabungan\DepositProgramTransactionRequest;
use App\Http\Resources\ProgramTabungan\ProgramTransactionResource;
use App\Models\PaymentMethod;
use App\Models\ProgramAccount;
use App\Models\ProgramObligation;
use App\Models\ProgramTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ProgramTransactionController extends Controller
{
  /**
   * List semua transaksi untuk account tertentu
   * GET /api/program-accounts/{account_id}/transactions
   */
  public function index(Request $request, int $accountId): JsonResponse
  {
    try {
      $member = $request->attributes->get('member');
      $user = Auth::user();

      // Verify account belongs to member
      $account = ProgramAccount::where('member_id', $member->id)
        ->where('cooperative_id', $user->cooperative_id)
        ->find($accountId);

      if (!$account) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening tabungan tidak ditemukan',
        ], 404);
      }

      $perPage = $request->get('per_page', 15);
      $transactionType = $request->get('transaction_type');
      $confirmationStatus = $request->get('confirmation_status');
      $startDate = $request->get('start_date');
      $endDate = $request->get('end_date');

      $query = ProgramTransaction::where('program_account_id', $account->id)
        ->with(['paymentMethod:id,name', 'programObligation:id,installment_number,period_year,period_month'])
        ->orderByDesc('transaction_date')
        ->orderByDesc('created_at');

      if ($transactionType) {
        $query->where('transaction_type', $transactionType);
      }

      if ($confirmationStatus) {
        $query->where('confirmation_status', $confirmationStatus);
      }

      if ($startDate) {
        $query->where('transaction_date', '>=', $startDate);
      }

      if ($endDate) {
        $query->where('transaction_date', '<=', $endDate);
      }

      $transactions = $query->paginate($perPage);

      // Calculate summary
      $allTransactions = ProgramTransaction::where('program_account_id', $account->id)
        ->where('confirmation_status', 'confirmed')
        ->get();

      $summary = [
        'total_deposits' => (float) $allTransactions->where('transaction_type', 'deposit')->sum('amount'),
        'total_withdrawals' => (float) $allTransactions->where('transaction_type', 'withdrawal')->sum('amount'),
        'total_booking' => (float) $allTransactions->where('transaction_type', 'booking')->sum('amount'),
        'total_refund' => (float) $allTransactions->where('transaction_type', 'refund')->sum('amount'),
        'pending_count' => ProgramTransaction::where('program_account_id', $account->id)
          ->where('confirmation_status', 'pending')
          ->count(),
      ];

      return response()->json([
        'success' => true,
        'message' => 'Daftar transaksi berhasil diambil',
        'data' => [
          'transactions' => ProgramTransactionResource::collection($transactions),
          'summary' => $summary,
          'pagination' => [
            'current_page' => $transactions->currentPage(),
            'last_page' => $transactions->lastPage(),
            'per_page' => $transactions->perPage(),
            'total' => $transactions->total(),
            'from' => $transactions->firstItem(),
            'to' => $transactions->lastItem(),
          ],
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar transaksi',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Detail transaksi tertentu
   * GET /api/program-accounts/{account_id}/transactions/{id}
   */
  public function show(Request $request, int $accountId, int $id): JsonResponse
  {
    try {
      $member = $request->attributes->get('member');
      $user = Auth::user();

      // Verify account belongs to member
      $account = ProgramAccount::where('member_id', $member->id)
        ->where('cooperative_id', $user->cooperative_id)
        ->find($accountId);

      if (!$account) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening tabungan tidak ditemukan',
        ], 404);
      }

      $transaction = ProgramTransaction::where('program_account_id', $account->id)
        ->with(['paymentMethod', 'programObligation', 'processedBy:id,name'])
        ->find($id);

      if (!$transaction) {
        return response()->json([
          'success' => false,
          'message' => 'Transaksi tidak ditemukan',
        ], 404);
      }

      return response()->json([
        'success' => true,
        'message' => 'Detail transaksi berhasil diambil',
        'data' => new ProgramTransactionResource($transaction),
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail transaksi',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Create deposit transaction (Bayar Tagihan)
   * POST /api/program-accounts/{account_id}/transactions/deposit
   */
  public function deposit(DepositProgramTransactionRequest $request, int $accountId): JsonResponse
  {
    try {
      $member = $request->attributes->get('member');
      $user = Auth::user();

      // Verify account belongs to member
      $account = ProgramAccount::where('member_id', $member->id)
        ->where('cooperative_id', $user->cooperative_id)
        ->find($accountId);

      if (!$account) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening tabungan tidak ditemukan',
        ], 404);
      }

      // Verify payment method exists and is active
      $paymentMethod = PaymentMethod::where('is_active', true)
        ->find($request->payment_method_id);

      if (!$paymentMethod) {
        return response()->json([
          'success' => false,
          'message' => 'Metode pembayaran tidak ditemukan atau tidak aktif',
        ], 404);
      }

      // Verify obligation (wajib diisi)
      $obligation = ProgramObligation::where('program_account_id', $account->id)
        ->find($request->program_obligation_id);

      if (!$obligation) {
        return response()->json([
          'success' => false,
          'message' => 'Jadwal tagihan tidak ditemukan',
        ], 404);
      }

      // Check if obligation is already paid
      if ($obligation->status === 'paid' || $obligation->remaining_amount <= 0) {
        return response()->json([
          'success' => false,
          'message' => 'Tagihan ini sudah lunas dan tidak dapat dibayar lagi',
        ], 422);
      }

      // Validate amount tidak melebihi remaining_amount (boleh partial payment)
      if ($request->amount > $obligation->remaining_amount) {
        return response()->json([
          'success' => false,
          'message' => 'Jumlah pembayaran tidak boleh melebihi sisa tagihan. Maksimal: Rp ' . number_format($obligation->remaining_amount, 0, ',', '.'),
        ], 422);
      }

      // Handle file upload
      $transferProofPath = null;
      if ($request->hasFile('transfer_proof')) {
        $file = $request->file('transfer_proof');
        $transferProofPath = $file->store('program-tabungan/transfer-proofs/' . $member->id, 'public');
      }

      // Generate reference number
      $referenceNumber = NumberGenerator::generateProgramTransactionReferenceNumber($user->cooperative_id);

      // Create transaction
      $transaction = DB::transaction(function () use (
        $user,
        $account,
        $obligation,
        $paymentMethod,
        $request,
        $referenceNumber,
        $transferProofPath
      ) {
        $transaction = ProgramTransaction::create([
          'cooperative_id' => $user->cooperative_id,
          'program_account_id' => $account->id,
          'program_obligation_id' => $obligation->id,
          'reference_number' => $referenceNumber,
          'transaction_type' => 'deposit',
          'amount' => $request->amount,
          'balance_before' => $account->balance,
          'balance_after' => $account->balance, // Will be updated after admin confirms
          'payment_method_id' => $paymentMethod->id,
          'transfer_proof' => $transferProofPath,
          'confirmation_status' => 'pending',
          'description' => $request->description ?? "Pembayaran tagihan {$obligation->period_label}",
          'transaction_date' => Carbon::now()->format('Y-m-d'),
        ]);

        return $transaction;
      });

      $transaction->load(['paymentMethod', 'programObligation']);

      return response()->json([
        'success' => true,
        'message' => 'Pembayaran tagihan sedang menunggu konfirmasi admin',
        'data' => [
          'transaction' => new ProgramTransactionResource($transaction),
          'account' => [
            'id' => $account->id,
            'account_number' => $account->account_number,
            'current_balance' => (float) $account->balance,
            'expected_balance' => (float) $account->balance + $request->amount,
            'note' => 'Balance akan diupdate setelah admin mengkonfirmasi transaksi',
          ],
        ],
      ], 201);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal membuat transaksi deposit',
        'error' => $e->getMessage(),
      ], 500);
    }
  }
}
