<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SavingWithdrawal;
use App\Models\SavingAccount;
use App\Models\MemberBankAccount;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SavingWithdrawalController extends Controller
{
  /**
   * Get list of saving withdrawal requests
   * 
   * @param Request $request
   * @return JsonResponse
   */
  public function index(Request $request): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

      $perPage = $request->get('per_page', 15);
      $status = $request->get('status');

      $query = SavingWithdrawal::with([
        'savingAccount.savingType',
        'memberBankAccount'
      ])
        ->where('member_id', $member->id)
        ->orderBy('created_at', 'desc');

      if ($status) {
        $query->where('status', $status);
      }

      $withdrawals = $query->paginate($perPage);

      $formattedWithdrawals = $withdrawals->map(function ($withdrawal) {
        return [
          'id' => $withdrawal->id,
          'bank_reference_number' => $withdrawal->bank_reference_number,
          'amount' => $withdrawal->amount,
          'reason' => $withdrawal->reason,
          'status' => $withdrawal->status,
          'request_date' => $withdrawal->request_date->format('Y-m-d'),
          'approval_date' => $withdrawal->approval_date?->format('Y-m-d'),
          'disbursement_date' => $withdrawal->disbursement_date?->format('Y-m-d'),
          'approval_notes' => $withdrawal->approval_notes,
          'disbursement_method' => $withdrawal->disbursement_method,
          'saving_account' => [
            'id' => $withdrawal->savingAccount->id,
            'account_number' => $withdrawal->savingAccount->account_number,
            'saving_type' => [
              'id' => $withdrawal->savingAccount->savingType->id,
              'name' => $withdrawal->savingAccount->savingType->name,
              'code' => $withdrawal->savingAccount->savingType->code,
            ],
            'balance' => $withdrawal->savingAccount->balance,
          ],
          'member_bank_account' => [
            'id' => $withdrawal->memberBankAccount->id,
            'bank_name' => $withdrawal->memberBankAccount->bank_name,
            'account_number' => $withdrawal->memberBankAccount->account_number,
            'account_holder_name' => $withdrawal->memberBankAccount->account_holder_name,
          ],
          'created_at' => $withdrawal->created_at->format('Y-m-d H:i:s'),
          'updated_at' => $withdrawal->updated_at->format('Y-m-d H:i:s'),
        ];
      });

      return response()->json([
        'success' => true,
        'message' => 'Daftar permintaan penarikan berhasil diambil',
        'data' => [
          'withdrawals' => $formattedWithdrawals,
          'pagination' => [
            'current_page' => $withdrawals->currentPage(),
            'last_page' => $withdrawals->lastPage(),
            'per_page' => $withdrawals->perPage(),
            'total' => $withdrawals->total(),
            'from' => $withdrawals->firstItem(),
            'to' => $withdrawals->lastItem(),
          ],
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar permintaan penarikan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Get saving withdrawal detail by ID
   * 
   * @param int $id
   * @return JsonResponse
   */
  public function show(int $id): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

      $withdrawal = SavingWithdrawal::with([
        'savingAccount.savingType',
        'memberBankAccount',
        'approvedBy',
        'disbursedBy'
      ])
        ->where('member_id', $member->id)
        ->find($id);

      if (!$withdrawal) {
        return response()->json([
          'success' => false,
          'message' => 'Permintaan penarikan tidak ditemukan',
        ], 404);
      }

      $data = [
        'id' => $withdrawal->id,
        'bank_reference_number' => $withdrawal->bank_reference_number,
        'amount' => $withdrawal->amount,
        'reason' => $withdrawal->reason,
        'status' => $withdrawal->status,
        'request_date' => $withdrawal->request_date->format('Y-m-d'),
        'approval_date' => $withdrawal->approval_date?->format('Y-m-d'),
        'disbursement_date' => $withdrawal->disbursement_date?->format('Y-m-d'),
        'approval_notes' => $withdrawal->approval_notes,
        'disbursement_method' => $withdrawal->disbursement_method,
        'saving_account' => [
          'id' => $withdrawal->savingAccount->id,
          'account_number' => $withdrawal->savingAccount->account_number,
          'saving_type' => [
            'id' => $withdrawal->savingAccount->savingType->id,
            'name' => $withdrawal->savingAccount->savingType->name,
            'code' => $withdrawal->savingAccount->savingType->code,
          ],
          'balance' => $withdrawal->savingAccount->balance,
        ],
        'member_bank_account' => [
          'id' => $withdrawal->memberBankAccount->id,
          'bank_name' => $withdrawal->memberBankAccount->bank_name,
          'account_number' => $withdrawal->memberBankAccount->account_number,
          'account_holder_name' => $withdrawal->memberBankAccount->account_holder_name,
        ],
        'approved_by' => $withdrawal->approvedBy ? [
          'id' => $withdrawal->approvedBy->id,
          'name' => $withdrawal->approvedBy->name,
        ] : null,
        'disbursed_by' => $withdrawal->disbursedBy ? [
          'id' => $withdrawal->disbursedBy->id,
          'name' => $withdrawal->disbursedBy->name,
        ] : null,
        'created_at' => $withdrawal->created_at->format('Y-m-d H:i:s'),
        'updated_at' => $withdrawal->updated_at->format('Y-m-d H:i:s'),
      ];

      return response()->json([
        'success' => true,
        'message' => 'Detail permintaan penarikan berhasil diambil',
        'data' => $data,
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail permintaan penarikan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Create new saving withdrawal request
   * 
   * @param Request $request
   * @return JsonResponse
   */
  public function store(Request $request): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

      $validator = Validator::make($request->all(), [
        'saving_account_id' => 'required|integer|exists:saving_accounts,id',
        'amount' => 'required|numeric|min:1',
        'reason' => 'nullable|string|max:500',
        'member_bank_account_id' => 'required|integer|exists:member_bank_accounts,id',
      ]);

      if ($validator->fails()) {
        return response()->json([
          'success' => false,
          'message' => 'Validasi gagal',
          'errors' => $validator->errors(),
        ], 422);
      }

      // Verify saving account belongs to member
      $savingAccount = SavingAccount::where('member_id', $member->id)
        ->find($request->saving_account_id);

      if (!$savingAccount) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening simpanan tidak ditemukan atau bukan milik Anda',
        ], 404);
      }

      // Verify member bank account belongs to member
      $memberBankAccount = MemberBankAccount::where('member_id', $member->id)
        ->where('is_active', true)
        ->find($request->member_bank_account_id);

      if (!$memberBankAccount) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening bank tidak ditemukan atau tidak aktif',
        ], 404);
      }

      // Check if withdrawal amount is valid
      if ($request->amount > $savingAccount->balance) {
        return response()->json([
          'success' => false,
          'message' => 'Jumlah penarikan melebihi saldo yang tersedia',
        ], 422);
      }

      // Check minimum withdrawal amount (if any)
      $minimumWithdrawal = $savingAccount->savingType->minimum_withdrawal ?? 0;
      if ($minimumWithdrawal > 0 && $request->amount < $minimumWithdrawal) {
        return response()->json([
          'success' => false,
          'message' => "Jumlah penarikan minimal Rp " . number_format($minimumWithdrawal, 0, ',', '.'),
        ], 422);
      }

      DB::beginTransaction();

      try {
        $withdrawal = SavingWithdrawal::create([
          'cooperative_id' => $member->cooperative_id,
          'member_id' => $member->id,
          'saving_account_id' => $request->saving_account_id,
          'amount' => $request->amount,
          'reason' => $request->reason,
          'member_bank_account_id' => $request->member_bank_account_id,
          'status' => 'requested',
          'request_date' => now()->toDateString(),
        ]);

        DB::commit();

        return response()->json([
          'success' => true,
          'message' => 'Permintaan penarikan berhasil dibuat',
          'data' => [
            'id' => $withdrawal->id,
            'bank_reference_number' => $withdrawal->bank_reference_number,
            'amount' => $withdrawal->amount,
            'status' => $withdrawal->status,
            'request_date' => $withdrawal->request_date->format('Y-m-d'),
          ],
        ], 201);
      } catch (\Exception $e) {
        DB::rollBack();
        throw $e;
      }
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal membuat permintaan penarikan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Cancel saving withdrawal request
   * 
   * @param int $id
   * @return JsonResponse
   */
  public function cancel(int $id): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

      $withdrawal = SavingWithdrawal::where('member_id', $member->id)
        ->find($id);

      if (!$withdrawal) {
        return response()->json([
          'success' => false,
          'message' => 'Permintaan penarikan tidak ditemukan',
        ], 404);
      }

      if ($withdrawal->status !== 'requested') {
        return response()->json([
          'success' => false,
          'message' => 'Permintaan penarikan tidak dapat dibatalkan karena sudah diproses',
        ], 422);
      }

      $withdrawal->update([
        'status' => 'cancelled',
        'approval_date' => now()->toDateString(),
        'approval_notes' => 'Dibatalkan oleh anggota',
      ]);

      return response()->json([
        'success' => true,
        'message' => 'Permintaan penarikan berhasil dibatalkan',
        'data' => [
          'id' => $withdrawal->id,
          'status' => $withdrawal->status,
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal membatalkan permintaan penarikan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }
}
