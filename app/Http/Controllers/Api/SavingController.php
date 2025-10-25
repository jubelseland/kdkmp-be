<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\Member;
use App\Models\SavingTransaction;
use App\Models\SavingObligation;
use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class SavingController extends Controller
{
  /**
   * Get list of saving accounts for authenticated member
   * GET /api/savings/accounts
   */
  public function getSavingAccounts(Request $request)
  {
    try {
      $user = Auth::user();

      if (!$user) {
        return response()->json([
          'success' => false,
          'message' => 'User tidak terautentikasi'
        ], 401);
      }

      // Get member data
      $member = Member::where('user_id', $user->id)->first();

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan'
        ], 404);
      }

      // Get saving accounts with related data
      $savingAccounts = SavingAccount::with(['savingType', 'cooperative'])
        ->where('member_id', $member->id)
        ->where('cooperative_id', $user->cooperative_id)
        ->get();

      // Format response data
      $formattedAccounts = $savingAccounts->map(function ($account) {
        return [
          'id' => $account->id,
          'account_number' => $account->account_number,
          'balance' => number_format($account->balance, 2, ',', '.'),
          'balance_raw' => $account->balance,
          'total_deposits' => number_format($account->total_deposits, 2, ',', '.'),
          'total_deposits_raw' => $account->total_deposits,
          'total_withdrawals' => number_format($account->total_withdrawals, 2, ',', '.'),
          'total_withdrawals_raw' => $account->total_withdrawals,
          'saving_type' => [
            'id' => $account->savingType->id,
            'name' => $account->savingType->name,
            'code' => $account->savingType->code,
            'minimum_amount' => number_format($account->savingType->minimum_amount, 2, ',', '.'),
            'minimum_amount_raw' => $account->savingType->minimum_amount,
            'is_mandatory' => $account->savingType->is_mandatory,
            'is_withdrawable' => $account->savingType->is_withdrawable,
            'description' => $account->savingType->description,
          ],
          'cooperative' => [
            'id' => $account->cooperative->id,
            'name' => $account->cooperative->name,
            'legal_number' => $account->cooperative->legal_number,
          ],
          'created_at' => $account->created_at,
          'updated_at' => $account->updated_at,
        ];
      });

      return response()->json([
        'success' => true,
        'message' => 'Daftar rekening tabungan berhasil diambil',
        'data' => [
          'accounts' => $formattedAccounts,
          'total_accounts' => $savingAccounts->count(),
          'total_balance' => number_format($savingAccounts->sum('balance'), 2, ',', '.'),
          'total_balance_raw' => $savingAccounts->sum('balance'),
        ]
      ]);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Terjadi kesalahan server: ' . $e->getMessage()
      ], 500);
    }
  }

  /**
   * Get detail of specific saving account
   * GET /api/savings/accounts/{account_id}
   */
  public function getSavingAccountDetail(Request $request, $accountId)
  {
    try {
      $user = Auth::user();

      if (!$user) {
        return response()->json([
          'success' => false,
          'message' => 'User tidak terautentikasi'
        ], 401);
      }

      // Get member data
      $member = Member::where('user_id', $user->id)->first();

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan'
        ], 404);
      }

      // Get saving account with related data
      $savingAccount = SavingAccount::with(['savingType', 'cooperative', 'savingTransactions' => function ($query) {
        $query->orderBy('created_at', 'desc')->limit(10); // Get last 10 transactions
      }])
        ->where('id', $accountId)
        ->where('member_id', $member->id)
        ->where('cooperative_id', $user->cooperative_id)
        ->first();

      if (!$savingAccount) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening tabungan tidak ditemukan'
        ], 404);
      }

      // Format recent transactions
      $recentTransactions = $savingAccount->savingTransactions->map(function ($transaction) {
        return [
          'id' => $transaction->id,
          'reference_number' => $transaction->reference_number,
          'transaction_type' => $transaction->transaction_type,
          'amount' => number_format($transaction->amount, 2, ',', '.'),
          'amount_raw' => $transaction->amount,
          'balance_after' => number_format($transaction->balance_after, 2, ',', '.'),
          'balance_after_raw' => $transaction->balance_after,
          'confirmation_status' => $transaction->confirmation_status,
          'description' => $transaction->description,
          'transaction_date' => $transaction->transaction_date,
          'created_at' => $transaction->created_at,
        ];
      });

      // Format response data
      $formattedAccount = [
        'id' => $savingAccount->id,
        'account_number' => $savingAccount->account_number,
        'balance' => number_format($savingAccount->balance, 2, ',', '.'),
        'balance_raw' => $savingAccount->balance,
        'total_deposits' => number_format($savingAccount->total_deposits, 2, ',', '.'),
        'total_deposits_raw' => $savingAccount->total_deposits,
        'total_withdrawals' => number_format($savingAccount->total_withdrawals, 2, ',', '.'),
        'total_withdrawals_raw' => $savingAccount->total_withdrawals,
        'saving_type' => [
          'id' => $savingAccount->savingType->id,
          'name' => $savingAccount->savingType->name,
          'code' => $savingAccount->savingType->code,
          'minimum_amount' => number_format($savingAccount->savingType->minimum_amount, 2, ',', '.'),
          'minimum_amount_raw' => $savingAccount->savingType->minimum_amount,
          'is_mandatory' => $savingAccount->savingType->is_mandatory,
          'is_withdrawable' => $savingAccount->savingType->is_withdrawable,
          'description' => $savingAccount->savingType->description,
        ],
        'cooperative' => [
          'id' => $savingAccount->cooperative->id,
          'name' => $savingAccount->cooperative->name,
          'legal_number' => $savingAccount->cooperative->legal_number,
          'address' => $savingAccount->cooperative->address,
          'phone' => $savingAccount->cooperative->phone,
          'email' => $savingAccount->cooperative->email,
        ],
        'recent_transactions' => $recentTransactions,
        'created_at' => $savingAccount->created_at,
        'updated_at' => $savingAccount->updated_at,
      ];

      return response()->json([
        'success' => true,
        'message' => 'Detail rekening tabungan berhasil diambil',
        'data' => $formattedAccount
      ]);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Terjadi kesalahan server: ' . $e->getMessage()
      ], 500);
    }
  }

  /**
   * Get total balance of all saving accounts
   * GET /api/savings/total-balance
   */
  public function getTotalBalance(Request $request)
  {
    try {
      $user = Auth::user();

      if (!$user) {
        return response()->json([
          'success' => false,
          'message' => 'User tidak terautentikasi'
        ], 401);
      }

      // Get member data
      $member = Member::where('user_id', $user->id)->first();

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan'
        ], 404);
      }

      // Get saving accounts summary
      $savingAccounts = SavingAccount::with('savingType')
        ->where('member_id', $member->id)
        ->where('cooperative_id', $user->cooperative_id)
        ->get();

      // Calculate totals
      $totalBalance = $savingAccounts->sum('balance');
      $totalDeposits = $savingAccounts->sum('total_deposits');
      $totalWithdrawals = $savingAccounts->sum('total_withdrawals');

      // Group by saving type
      $balanceByType = $savingAccounts->groupBy('saving_type_id')->map(function ($accounts, $typeId) {
        $savingType = $accounts->first()->savingType;
        return [
          'saving_type' => [
            'id' => $savingType->id,
            'name' => $savingType->name,
            'code' => $savingType->code,
          ],
          'balance' => number_format($accounts->sum('balance'), 2, ',', '.'),
          'balance_raw' => $accounts->sum('balance'),
          'account_count' => $accounts->count(),
        ];
      })->values();

      return response()->json([
        'success' => true,
        'message' => 'Total saldo berhasil diambil',
        'data' => [
          'total_balance' => number_format($totalBalance, 2, ',', '.'),
          'total_balance_raw' => $totalBalance,
          'total_deposits' => number_format($totalDeposits, 2, ',', '.'),
          'total_deposits_raw' => $totalDeposits,
          'total_withdrawals' => number_format($totalWithdrawals, 2, ',', '.'),
          'total_withdrawals_raw' => $totalWithdrawals,
          'total_accounts' => $savingAccounts->count(),
          'balance_by_type' => $balanceByType,
          'member' => [
            'id' => $member->id,
            'member_number' => $member->member_number,
            'full_name' => $member->full_name,
          ],
          'cooperative' => [
            'id' => $user->cooperative_id,
            'name' => $user->cooperative->name ?? 'N/A',
          ],
        ]
      ]);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Terjadi kesalahan server: ' . $e->getMessage()
      ], 500);
    }
  }

  /**
   * Make a deposit to saving account
   * POST /api/savings/deposit
   */
  public function deposit(Request $request)
  {
    try {
      $user = Auth::user();

      if (!$user) {
        return response()->json([
          'success' => false,
          'message' => 'User tidak terautentikasi'
        ], 401);
      }

      // Get member data
      $member = Member::where('user_id', $user->id)->first();

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan'
        ], 404);
      }

      // Validate request
      $validator = Validator::make($request->all(), [
        'saving_account_id' => ['required', 'integer', 'exists:saving_accounts,id'],
        'amount' => ['required', 'numeric', 'min:1'],
        'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
        'transfer_proof' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
        'description' => ['nullable', 'string', 'max:255'],
      ]);

      if ($validator->fails()) {
        return response()->json([
          'success' => false,
          'message' => 'Validasi gagal',
          'errors' => $validator->errors()
        ], 422);
      }

      // Verify saving account belongs to member
      $savingAccount = SavingAccount::where('id', $request->saving_account_id)
        ->where('member_id', $member->id)
        ->where('cooperative_id', $user->cooperative_id)
        ->first();

      if (!$savingAccount) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening tabungan tidak ditemukan atau tidak dapat diakses'
        ], 404);
      }

      // Check minimum amount for saving type
      $minimumAmount = $savingAccount->savingType->minimum_amount;
      if ($minimumAmount > 0 && $request->amount < $minimumAmount) {
        return response()->json([
          'success' => false,
          'message' => 'Jumlah setoran minimal ' . number_format($minimumAmount, 2, ',', '.')
        ], 422);
      }

      // Generate reference number
      $referenceNumber = $this->generateTransactionReferenceNumber();

      // Handle file upload
      $transferProofPath = null;
      if ($request->hasFile('transfer_proof')) {
        $file = $request->file('transfer_proof');
        $transferProofPath = $file->store('transfer-proofs/' . $member->id, 'public');
      }

      // Create transaction
      $transaction = SavingTransaction::create([
        'cooperative_id' => $user->cooperative_id,
        'saving_account_id' => $savingAccount->id,
        'reference_number' => $referenceNumber,
        'transaction_type' => $this->getTransactionTypeFromSavingType($savingAccount->savingType->code),
        'amount' => $request->amount,
        'balance_before' => $savingAccount->balance,
        'balance_after' => $savingAccount->balance + $request->amount,
        'payment_method_id' => $request->payment_method_id,
        'transfer_proof' => $transferProofPath,
        'confirmation_status' => 'pending',
        'description' => $request->description ?? 'Setoran tabungan',
        'transaction_date' => now()->toDateString(),
      ]);

      // Update saving account balance
      $savingAccount->update([
        'balance' => $savingAccount->balance + $request->amount,
        'total_deposits' => $savingAccount->total_deposits + $request->amount,
      ]);

      return response()->json([
        'success' => true,
        'message' => 'Setoran berhasil dilakukan. Menunggu konfirmasi admin.',
        'data' => [
          'transaction' => [
            'id' => $transaction->id,
            'reference_number' => $transaction->reference_number,
            'amount' => number_format($transaction->amount, 2, ',', '.'),
            'amount_raw' => $transaction->amount,
            'balance_after' => number_format($transaction->balance_after, 2, ',', '.'),
            'balance_after_raw' => $transaction->balance_after,
            'confirmation_status' => $transaction->confirmation_status,
            'description' => $transaction->description,
            'transaction_date' => $transaction->transaction_date,
            'created_at' => $transaction->created_at,
          ],
          'saving_account' => [
            'id' => $savingAccount->id,
            'account_number' => $savingAccount->account_number,
            'new_balance' => number_format($savingAccount->balance, 2, ',', '.'),
            'new_balance_raw' => $savingAccount->balance,
          ]
        ]
      ], 201);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Terjadi kesalahan server: ' . $e->getMessage()
      ], 500);
    }
  }

  /**
   * Get transaction history
   * GET /api/savings/transactions
   */
  public function getTransactions(Request $request)
  {
    try {
      $user = Auth::user();

      if (!$user) {
        return response()->json([
          'success' => false,
          'message' => 'User tidak terautentikasi'
        ], 401);
      }

      // Get member data
      $member = Member::where('user_id', $user->id)->first();

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan'
        ], 404);
      }

      // Get saving accounts for this member
      $savingAccountIds = SavingAccount::where('member_id', $member->id)
        ->where('cooperative_id', $user->cooperative_id)
        ->pluck('id');

      // Build query
      $query = SavingTransaction::with(['savingAccount.savingType', 'paymentMethod'])
        ->whereIn('saving_account_id', $savingAccountIds)
        ->where('cooperative_id', $user->cooperative_id);

      // Apply filters
      if ($request->has('saving_account_id')) {
        $query->where('saving_account_id', $request->saving_account_id);
      }

      if ($request->has('transaction_type')) {
        $query->where('transaction_type', $request->transaction_type);
      }

      if ($request->has('confirmation_status')) {
        $query->where('confirmation_status', $request->confirmation_status);
      }

      if ($request->has('date_from')) {
        $query->where('transaction_date', '>=', $request->date_from);
      }

      if ($request->has('date_to')) {
        $query->where('transaction_date', '<=', $request->date_to);
      }

      // Pagination
      $perPage = $request->get('per_page', 15);
      $transactions = $query->orderBy('created_at', 'desc')->paginate($perPage);

      // Format response
      $formattedTransactions = $transactions->map(function ($transaction) {
        return [
          'id' => $transaction->id,
          'reference_number' => $transaction->reference_number,
          'transaction_type' => $transaction->transaction_type,
          'amount' => number_format($transaction->amount, 2, ',', '.'),
          'amount_raw' => $transaction->amount,
          'balance_after' => number_format($transaction->balance_after, 2, ',', '.'),
          'balance_after_raw' => $transaction->balance_after,
          'confirmation_status' => $transaction->confirmation_status,
          'description' => $transaction->description,
          'transaction_date' => $transaction->transaction_date,
          'saving_account' => [
            'id' => $transaction->savingAccount->id,
            'account_number' => $transaction->savingAccount->account_number,
            'saving_type' => [
              'name' => $transaction->savingAccount->savingType->name,
              'code' => $transaction->savingAccount->savingType->code,
            ]
          ],
          'payment_method' => [
            'id' => $transaction->paymentMethod->id,
            'name' => $transaction->paymentMethod->name,
          ],
          'created_at' => $transaction->created_at,
        ];
      });

      return response()->json([
        'success' => true,
        'message' => 'Riwayat transaksi berhasil diambil',
        'data' => [
          'transactions' => $formattedTransactions,
          'pagination' => [
            'current_page' => $transactions->currentPage(),
            'last_page' => $transactions->lastPage(),
            'per_page' => $transactions->perPage(),
            'total' => $transactions->total(),
            'from' => $transactions->firstItem(),
            'to' => $transactions->lastItem(),
          ]
        ]
      ]);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Terjadi kesalahan server: ' . $e->getMessage()
      ], 500);
    }
  }

  /**
   * Get transaction detail
   * GET /api/savings/transactions/{transaction_id}
   */
  public function getTransactionDetail(Request $request, $transactionId)
  {
    try {
      $user = Auth::user();

      if (!$user) {
        return response()->json([
          'success' => false,
          'message' => 'User tidak terautentikasi'
        ], 401);
      }

      // Get member data
      $member = Member::where('user_id', $user->id)->first();

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan'
        ], 404);
      }

      // Get transaction with related data
      $transaction = SavingTransaction::with([
        'savingAccount.savingType',
        'paymentMethod',
        'savingAccount.member'
      ])
        ->where('id', $transactionId)
        ->where('cooperative_id', $user->cooperative_id)
        ->first();

      if (!$transaction) {
        return response()->json([
          'success' => false,
          'message' => 'Transaksi tidak ditemukan'
        ], 404);
      }

      // Verify transaction belongs to member
      if ($transaction->savingAccount->member_id !== $member->id) {
        return response()->json([
          'success' => false,
          'message' => 'Transaksi tidak dapat diakses'
        ], 403);
      }

      // Format response
      $formattedTransaction = [
        'id' => $transaction->id,
        'reference_number' => $transaction->reference_number,
        'transaction_type' => $transaction->transaction_type,
        'amount' => number_format($transaction->amount, 2, ',', '.'),
        'amount_raw' => $transaction->amount,
        'balance_before' => number_format($transaction->balance_before, 2, ',', '.'),
        'balance_before_raw' => $transaction->balance_before,
        'balance_after' => number_format($transaction->balance_after, 2, ',', '.'),
        'balance_after_raw' => $transaction->balance_after,
        'confirmation_status' => $transaction->confirmation_status,
        'rejection_reason' => $transaction->rejection_reason,
        'description' => $transaction->description,
        'transaction_date' => $transaction->transaction_date,
        'transfer_proof_url' => $transaction->transfer_proof ? Storage::url($transaction->transfer_proof) : null,
        'saving_account' => [
          'id' => $transaction->savingAccount->id,
          'account_number' => $transaction->savingAccount->account_number,
          'saving_type' => [
            'id' => $transaction->savingAccount->savingType->id,
            'name' => $transaction->savingAccount->savingType->name,
            'code' => $transaction->savingAccount->savingType->code,
            'description' => $transaction->savingAccount->savingType->description,
          ]
        ],
        'payment_method' => [
          'id' => $transaction->paymentMethod->id,
          'name' => $transaction->paymentMethod->name,
          'description' => $transaction->paymentMethod->description ?? null,
        ],
        'member' => [
          'id' => $transaction->savingAccount->member->id,
          'member_number' => $transaction->savingAccount->member->member_number,
          'full_name' => $transaction->savingAccount->member->full_name,
        ],
        'created_at' => $transaction->created_at,
        'updated_at' => $transaction->updated_at,
      ];

      return response()->json([
        'success' => true,
        'message' => 'Detail transaksi berhasil diambil',
        'data' => $formattedTransaction
      ]);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Terjadi kesalahan server: ' . $e->getMessage()
      ], 500);
    }
  }

  /**
   * Generate unique transaction reference number
   */
  private function generateTransactionReferenceNumber(): string
  {
    // Prefix TRX
    $prefix = 'TRX';

    // Tanggal saat ini
    $date = now();
    $day = $date->format('d');      // 2 digit tanggal
    $month = $date->format('m');    // 2 digit bulan
    $year = $date->format('Y');     // 4 digit tahun

    // Generate random string 4 karakter
    $random = strtoupper(substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 4));

    return $prefix . $day . $month . $year . $random;
  }

  /**
   * Get transaction type from saving type code
   */
  private function getTransactionTypeFromSavingType($savingTypeCode): string
  {
    switch (strtoupper($savingTypeCode)) {
      case 'POKOK':
        return 'pokok';
      case 'WAJIB':
        return 'wajib';
      case 'SUKARELA':
        return 'sukarela';
      default:
        return 'sukarela';
    }
  }

  /**
   * Get saving obligations (tagihan wajib)
   * GET /api/savings/obligations
   */
  public function getSavingObligations(Request $request)
  {
    try {
      $user = Auth::user();

      if (!$user) {
        return response()->json([
          'success' => false,
          'message' => 'User tidak terautentikasi'
        ], 401);
      }

      // Get member data
      $member = Member::where('user_id', $user->id)->first();

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan'
        ], 404);
      }

      // Build query for saving obligations
      $query = SavingObligation::with(['savingType'])
        ->where('member_id', $member->id)
        ->where('cooperative_id', $user->cooperative_id)
        ->where('is_release', true); // Only show released obligations

      // Apply filters
      if ($request->has('status')) {
        $query->where('status', $request->status);
      }

      if ($request->has('period_year')) {
        $query->where('period_year', $request->period_year);
      }

      if ($request->has('period_month')) {
        $query->where('period_month', $request->period_month);
      }

      if ($request->has('saving_type_id')) {
        $query->where('saving_type_id', $request->saving_type_id);
      }

      // Pagination
      $perPage = $request->get('per_page', 15);
      $obligations = $query->orderBy('period_year', 'desc')
        ->orderBy('period_month', 'desc')
        ->paginate($perPage);

      // Format response
      $formattedObligations = $obligations->map(function ($obligation) {
        return [
          'id' => $obligation->id,
          'period_year' => $obligation->period_year,
          'period_month' => $obligation->period_month,
          'period_display' => $this->formatPeriod($obligation->period_year, $obligation->period_month),
          'obligated_amount' => number_format($obligation->obligated_amount, 2, ',', '.'),
          'obligated_amount_raw' => (float) $obligation->obligated_amount,
          'paid_amount' => number_format($obligation->paid_amount, 2, ',', '.'),
          'paid_amount_raw' => (float) $obligation->paid_amount,
          'remaining_amount' => number_format($obligation->remaining_amount, 2, ',', '.'),
          'remaining_amount_raw' => (float) $obligation->remaining_amount,
          'status' => $obligation->status,
          'status_display' => $this->getStatusDisplay($obligation->status),
          'paid_off_date' => $obligation->paid_off_date,
          'saving_type' => [
            'id' => $obligation->savingType->id,
            'name' => $obligation->savingType->name,
            'code' => $obligation->savingType->code,
            'description' => $obligation->savingType->description,
          ],
          'created_at' => $obligation->created_at,
          'updated_at' => $obligation->updated_at,
        ];
      });

      // Calculate summary
      $totalObligations = $obligations->total();
      $totalObligatedAmount = $obligations->sum('obligated_amount');
      $totalPaidAmount = $obligations->sum('paid_amount');
      $totalRemainingAmount = $obligations->sum('remaining_amount');

      return response()->json([
        'success' => true,
        'message' => 'Daftar tagihan wajib berhasil diambil',
        'data' => [
          'obligations' => $formattedObligations,
          'summary' => [
            'total_obligations' => $totalObligations,
            'total_obligated_amount' => number_format($totalObligatedAmount, 2, ',', '.'),
            'total_obligated_amount_raw' => (float) $totalObligatedAmount,
            'total_paid_amount' => number_format($totalPaidAmount, 2, ',', '.'),
            'total_paid_amount_raw' => (float) $totalPaidAmount,
            'total_remaining_amount' => number_format($totalRemainingAmount, 2, ',', '.'),
            'total_remaining_amount_raw' => (float) $totalRemainingAmount,
          ],
          'pagination' => [
            'current_page' => $obligations->currentPage(),
            'last_page' => $obligations->lastPage(),
            'per_page' => $obligations->perPage(),
            'total' => $obligations->total(),
            'from' => $obligations->firstItem(),
            'to' => $obligations->lastItem(),
          ]
        ]
      ]);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Terjadi kesalahan server: ' . $e->getMessage()
      ], 500);
    }
  }

  /**
   * Get saving obligation detail
   * GET /api/savings/obligations/{obligation_id}
   */
  public function getSavingObligationDetail(Request $request, $obligationId)
  {
    try {
      $user = Auth::user();

      if (!$user) {
        return response()->json([
          'success' => false,
          'message' => 'User tidak terautentikasi'
        ], 401);
      }

      // Get member data
      $member = Member::where('user_id', $user->id)->first();

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan'
        ], 404);
      }

      // Get obligation with related data
      $obligation = SavingObligation::with([
        'savingType',
        'member'
      ])
        ->where('id', $obligationId)
        ->where('member_id', $member->id)
        ->where('cooperative_id', $user->cooperative_id)
        ->where('is_release', true)
        ->first();

      if (!$obligation) {
        return response()->json([
          'success' => false,
          'message' => 'Tagihan wajib tidak ditemukan'
        ], 404);
      }

      // Get related transactions
      $transactions = SavingTransaction::with(['paymentMethod'])
        ->where('saving_obligation_id', $obligation->id)
        ->orderBy('created_at', 'desc')
        ->get();

      // Format response
      $formattedObligation = [
        'id' => $obligation->id,
        'period_year' => $obligation->period_year,
        'period_month' => $obligation->period_month,
        'period_display' => $this->formatPeriod($obligation->period_year, $obligation->period_month),
        'obligated_amount' => number_format($obligation->obligated_amount, 2, ',', '.'),
        'obligated_amount_raw' => (float) $obligation->obligated_amount,
        'paid_amount' => number_format($obligation->paid_amount, 2, ',', '.'),
        'paid_amount_raw' => (float) $obligation->paid_amount,
        'remaining_amount' => number_format($obligation->remaining_amount, 2, ',', '.'),
        'remaining_amount_raw' => (float) $obligation->remaining_amount,
        'status' => $obligation->status,
        'status_display' => $this->getStatusDisplay($obligation->status),
        'paid_off_date' => $obligation->paid_off_date,
        'saving_type' => [
          'id' => $obligation->savingType->id,
          'name' => $obligation->savingType->name,
          'code' => $obligation->savingType->code,
          'description' => $obligation->savingType->description,
          'is_mandatory' => $obligation->savingType->is_mandatory,
          'is_withdrawable' => $obligation->savingType->is_withdrawable,
        ],
        'member' => [
          'id' => $obligation->member->id,
          'member_number' => $obligation->member->member_number,
          'full_name' => $obligation->member->full_name,
        ],
        'transactions' => $transactions->map(function ($transaction) {
          return [
            'id' => $transaction->id,
            'reference_number' => $transaction->reference_number,
            'amount' => number_format($transaction->amount, 2, ',', '.'),
            'amount_raw' => (float) $transaction->amount,
            'confirmation_status' => $transaction->confirmation_status,
            'description' => $transaction->description,
            'transaction_date' => $transaction->transaction_date,
            'payment_method' => [
              'id' => $transaction->paymentMethod->id,
              'name' => $transaction->paymentMethod->name,
            ],
            'created_at' => $transaction->created_at,
          ];
        }),
        'created_at' => $obligation->created_at,
        'updated_at' => $obligation->updated_at,
      ];

      return response()->json([
        'success' => true,
        'message' => 'Detail tagihan wajib berhasil diambil',
        'data' => $formattedObligation
      ]);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Terjadi kesalahan server: ' . $e->getMessage()
      ], 500);
    }
  }

  /**
   * Pay saving obligation(s)
   * POST /api/savings/obligations/pay
   * Supports both single and bulk payment
   */
  public function paySavingObligation(Request $request)
  {
    try {
      $user = Auth::user();

      if (!$user) {
        return response()->json([
          'success' => false,
          'message' => 'User tidak terautentikasi'
        ], 401);
      }

      // Get member data
      $member = Member::where('user_id', $user->id)->first();

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan'
        ], 404);
      }

      // Validate request - support both single and bulk payment
      $validator = Validator::make($request->all(), [
        'obligation_ids' => ['required', 'array', 'min:1'],
        'obligation_ids.*' => ['required', 'integer', 'exists:saving_obligations,id'],
        'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
        'transfer_proof' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
        'description' => ['nullable', 'string', 'max:255'],
      ]);

      if ($validator->fails()) {
        return response()->json([
          'success' => false,
          'message' => 'Validasi gagal',
          'errors' => $validator->errors()
        ], 422);
      }

      // Handle payment (works for both single and bulk)
      return $this->handlePayment($request, $member, $user);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Terjadi kesalahan server: ' . $e->getMessage()
      ], 500);
    }
  }


  /**
   * Handle payment (works for both single and bulk)
   */
  private function handlePayment($request, $member, $user)
  {
    $obligationIds = $request->obligation_ids;

    // Get all obligations
    $obligations = SavingObligation::with(['savingType'])
      ->whereIn('id', $obligationIds)
      ->where('member_id', $member->id)
      ->where('cooperative_id', $user->cooperative_id)
      ->where('is_release', true)
      ->get();

    if ($obligations->count() !== count($obligationIds)) {
      return response()->json([
        'success' => false,
        'message' => 'Beberapa tagihan wajib tidak ditemukan atau tidak dapat diakses'
      ], 404);
    }

    // Check if any obligation is already paid
    $paidObligations = $obligations->where('status', 'paid');
    if ($paidObligations->count() > 0) {
      $paidPeriods = $paidObligations->map(function ($obligation) {
        return $this->formatPeriod($obligation->period_year, $obligation->period_month);
      })->implode(', ');

      return response()->json([
        'success' => false,
        'message' => "Tagihan wajib berikut sudah lunas: {$paidPeriods}"
      ], 422);
    }

    // Group obligations by saving type
    $obligationsBySavingType = $obligations->groupBy('saving_type_id');

    $transactions = [];
    $updatedObligations = [];
    $updatedSavingAccounts = [];

    // Handle file upload
    $transferProofPath = null;
    if ($request->hasFile('transfer_proof')) {
      $file = $request->file('transfer_proof');
      $transferProofPath = $file->store('transfer-proofs/' . $member->id, 'public');
    }

    foreach ($obligationsBySavingType as $savingTypeId => $typeObligations) {
      // Get saving account for this saving type
      $savingAccount = SavingAccount::where('member_id', $member->id)
        ->where('saving_type_id', $savingTypeId)
        ->where('cooperative_id', $user->cooperative_id)
        ->first();

      if (!$savingAccount) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening tabungan tidak ditemukan untuk salah satu jenis tabungan'
        ], 404);
      }

      $totalAmount = 0;
      $balanceBefore = $savingAccount->balance;

      foreach ($typeObligations as $obligation) {
        // Pay full remaining amount for each obligation
        $paymentAmount = $obligation->remaining_amount;
        $totalAmount += $paymentAmount;

        // Generate reference number
        $referenceNumber = $this->generateTransactionReferenceNumber();

        // Create transaction
        $transaction = SavingTransaction::create([
          'cooperative_id' => $user->cooperative_id,
          'saving_account_id' => $savingAccount->id,
          'saving_obligation_id' => $obligation->id,
          'reference_number' => $referenceNumber,
          'transaction_type' => $this->getTransactionTypeFromSavingType($obligation->savingType->code),
          'amount' => $paymentAmount,
          'balance_before' => $balanceBefore,
          'balance_after' => $balanceBefore + $totalAmount,
          'payment_method_id' => $request->payment_method_id,
          'transfer_proof' => $transferProofPath,
          'confirmation_status' => 'pending',
          'description' => $request->description ?? 'Pembayaran tagihan wajib',
          'transaction_date' => now()->toDateString(),
        ]);

        $transactions[] = $transaction;

        // Update obligation
        $obligation->update([
          'paid_amount' => $obligation->obligated_amount,
          'remaining_amount' => 0,
          'status' => 'paid',
          'paid_off_date' => now()->toDateString(),
        ]);

        $updatedObligations[] = $obligation;
        $balanceBefore += $paymentAmount;
      }

      // Update saving account balance
      $savingAccount->update([
        'balance' => $savingAccount->balance + $totalAmount,
        'total_deposits' => $savingAccount->total_deposits + $totalAmount,
      ]);

      $updatedSavingAccounts[] = $savingAccount;
    }

    // Format response
    $formattedTransactions = collect($transactions)->map(function ($transaction) {
      return [
        'id' => $transaction->id,
        'reference_number' => $transaction->reference_number,
        'amount' => number_format($transaction->amount, 2, ',', '.'),
        'amount_raw' => (float) $transaction->amount,
        'confirmation_status' => $transaction->confirmation_status,
        'description' => $transaction->description,
        'transaction_date' => $transaction->transaction_date,
        'created_at' => $transaction->created_at,
      ];
    });

    $formattedObligations = collect($updatedObligations)->map(function ($obligation) {
      return [
        'id' => $obligation->id,
        'period_display' => $this->formatPeriod($obligation->period_year, $obligation->period_month),
        'paid_amount' => number_format($obligation->paid_amount, 2, ',', '.'),
        'paid_amount_raw' => (float) $obligation->paid_amount,
        'remaining_amount' => number_format($obligation->remaining_amount, 2, ',', '.'),
        'remaining_amount_raw' => (float) $obligation->remaining_amount,
        'status' => $obligation->status,
        'status_display' => $this->getStatusDisplay($obligation->status),
        'paid_off_date' => $obligation->paid_off_date,
      ];
    });

    $formattedSavingAccounts = collect($updatedSavingAccounts)->map(function ($account) {
      return [
        'id' => $account->id,
        'account_number' => $account->account_number,
        'new_balance' => number_format($account->balance, 2, ',', '.'),
        'new_balance_raw' => (float) $account->balance,
      ];
    });

    $totalPaidAmount = collect($transactions)->sum('amount');

    return response()->json([
      'success' => true,
      'message' => 'Pembayaran multiple tagihan wajib berhasil dilakukan. Menunggu konfirmasi admin.',
      'data' => [
        'transactions' => $formattedTransactions,
        'obligations' => $formattedObligations,
        'saving_accounts' => $formattedSavingAccounts,
        'summary' => [
          'total_obligations_paid' => count($updatedObligations),
          'total_amount' => number_format($totalPaidAmount, 2, ',', '.'),
          'total_amount_raw' => (float) $totalPaidAmount,
          'total_transactions' => count($transactions),
        ]
      ]
    ], 201);
  }

  /**
   * Format period display
   */
  private function formatPeriod($year, $month): string
  {
    $monthNames = [
      1 => 'Januari',
      2 => 'Februari',
      3 => 'Maret',
      4 => 'April',
      5 => 'Mei',
      6 => 'Juni',
      7 => 'Juli',
      8 => 'Agustus',
      9 => 'September',
      10 => 'Oktober',
      11 => 'November',
      12 => 'Desember'
    ];

    return $monthNames[$month] . ' ' . $year;
  }

  /**
   * Get status display
   */
  private function getStatusDisplay($status): string
  {
    $statusMap = [
      'pending' => 'Belum Lunas',
      'paid' => 'Lunas',
      'overdue' => 'Terlambat'
    ];

    return $statusMap[$status] ?? $status;
  }
}
