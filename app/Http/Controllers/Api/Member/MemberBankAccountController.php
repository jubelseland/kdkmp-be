<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Models\MemberBankAccount;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MemberBankAccountController extends Controller
{
  /**
   * Get list of member bank accounts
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
      $status = $request->get('status'); // active, inactive, all

      $query = $member->memberBankAccounts()
        ->orderBy('is_primary', 'desc')
        ->orderBy('is_active', 'desc')
        ->orderBy('created_at', 'desc');

      if ($status === 'active') {
        $query->where('is_active', true);
      } elseif ($status === 'inactive') {
        $query->where('is_active', false);
      }

      $bankAccounts = $query->paginate($perPage);

      $formattedBankAccounts = $bankAccounts->map(function ($account) {
        return [
          'id' => $account->id,
          'bank_name' => $account->bank_name,
          'account_number' => $account->account_number,
          'account_holder_name' => $account->account_holder_name,
          'is_active' => $account->is_active,
          'is_primary' => $account->is_primary,
          'description' => $account->description,
          'created_at' => $account->created_at->format('Y-m-d H:i:s'),
          'updated_at' => $account->updated_at->format('Y-m-d H:i:s'),
        ];
      });

      return response()->json([
        'success' => true,
        'message' => 'Daftar rekening bank berhasil diambil',
        'data' => [
          'bank_accounts' => $formattedBankAccounts,
          'pagination' => [
            'current_page' => $bankAccounts->currentPage(),
            'last_page' => $bankAccounts->lastPage(),
            'per_page' => $bankAccounts->perPage(),
            'total' => $bankAccounts->total(),
            'from' => $bankAccounts->firstItem(),
            'to' => $bankAccounts->lastItem(),
          ],
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar rekening bank',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Get member bank account detail by ID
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

      $bankAccount = $member->memberBankAccounts()
        ->find($id);

      if (!$bankAccount) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening bank tidak ditemukan',
        ], 404);
      }

      $data = [
        'id' => $bankAccount->id,
        'bank_name' => $bankAccount->bank_name,
        'account_number' => $bankAccount->account_number,
        'account_holder_name' => $bankAccount->account_holder_name,
        'is_active' => $bankAccount->is_active,
        'is_primary' => $bankAccount->is_primary,
        'description' => $bankAccount->description,
        'created_at' => $bankAccount->created_at->format('Y-m-d H:i:s'),
        'updated_at' => $bankAccount->updated_at->format('Y-m-d H:i:s'),
      ];

      return response()->json([
        'success' => true,
        'message' => 'Detail rekening bank berhasil diambil',
        'data' => $data,
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail rekening bank',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Create new member bank account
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
        'bank_name' => 'required|string|max:100',
        'account_number' => 'required|string|max:50',
        'account_holder_name' => 'required|string|max:100',
        'is_active' => 'boolean',
        'is_primary' => 'boolean',
        'description' => 'nullable|string|max:255',
      ]);

      if ($validator->fails()) {
        return response()->json([
          'success' => false,
          'message' => 'Validasi gagal',
          'errors' => $validator->errors(),
        ], 422);
      }

      // Check if account number already exists in this cooperative
      $existingAccount = MemberBankAccount::where('cooperative_id', $member->cooperative_id)
        ->where('account_number', $request->account_number)
        ->where('bank_name', $request->bank_name)
        ->first();

      if ($existingAccount) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening bank dengan nomor tersebut sudah terdaftar di koperasi ini',
        ], 422);
      }

      DB::beginTransaction();

      try {
        // If this is set as primary, unset other primary accounts
        if ($request->is_primary) {
          MemberBankAccount::where('member_id', $member->id)
            ->where('is_primary', true)
            ->update(['is_primary' => false]);
        }

        $bankAccount = MemberBankAccount::create([
          'cooperative_id' => $member->cooperative_id,
          'member_id' => $member->id,
          'bank_name' => $request->bank_name,
          'account_number' => $request->account_number,
          'account_holder_name' => $request->account_holder_name,
          'is_active' => $request->is_active ?? true,
          'is_primary' => $request->is_primary ?? false,
          'description' => $request->description,
        ]);

        DB::commit();

        return response()->json([
          'success' => true,
          'message' => 'Rekening bank berhasil ditambahkan',
          'data' => [
            'id' => $bankAccount->id,
            'bank_name' => $bankAccount->bank_name,
            'account_number' => $bankAccount->account_number,
            'account_holder_name' => $bankAccount->account_holder_name,
            'is_active' => $bankAccount->is_active,
            'is_primary' => $bankAccount->is_primary,
            'description' => $bankAccount->description,
          ],
        ], 201);
      } catch (\Exception $e) {
        DB::rollBack();
        throw $e;
      }
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal menambahkan rekening bank',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Update member bank account
   *
   * @param Request $request
   * @param int $id
   * @return JsonResponse
   */
  public function update(Request $request, int $id): JsonResponse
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

      $bankAccount = $member->memberBankAccounts()
        ->find($id);

      if (!$bankAccount) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening bank tidak ditemukan',
        ], 404);
      }

      $validator = Validator::make($request->all(), [
        'bank_name' => 'sometimes|required|string|max:100',
        'account_number' => 'sometimes|required|string|max:50',
        'account_holder_name' => 'sometimes|required|string|max:100',
        'is_active' => 'sometimes|boolean',
        'is_primary' => 'sometimes|boolean',
        'description' => 'nullable|string|max:255',
      ]);

      if ($validator->fails()) {
        return response()->json([
          'success' => false,
          'message' => 'Validasi gagal',
          'errors' => $validator->errors(),
        ], 422);
      }

      // Check if account number already exists in this cooperative (excluding current account)
      if ($request->has('account_number') || $request->has('bank_name')) {
        $existingAccount = MemberBankAccount::where('cooperative_id', $member->cooperative_id)
          ->where('id', '!=', $id)
          ->where('account_number', $request->account_number ?? $bankAccount->account_number)
          ->where('bank_name', $request->bank_name ?? $bankAccount->bank_name)
          ->first();

        if ($existingAccount) {
          return response()->json([
            'success' => false,
            'message' => 'Rekening bank dengan nomor tersebut sudah terdaftar di koperasi ini',
          ], 422);
        }
      }

      DB::beginTransaction();

      try {
        // If this is set as primary, unset other primary accounts
        if ($request->is_primary) {
          MemberBankAccount::where('member_id', $member->id)
            ->where('id', '!=', $id)
            ->where('is_primary', true)
            ->update(['is_primary' => false]);
        }

        $updateData = [];
        if ($request->has('bank_name')) $updateData['bank_name'] = $request->bank_name;
        if ($request->has('account_number')) $updateData['account_number'] = $request->account_number;
        if ($request->has('account_holder_name')) $updateData['account_holder_name'] = $request->account_holder_name;
        if ($request->has('is_active')) $updateData['is_active'] = $request->is_active;
        if ($request->has('is_primary')) $updateData['is_primary'] = $request->is_primary;
        if ($request->has('description')) $updateData['description'] = $request->description;

        $bankAccount->update($updateData);

        DB::commit();

        return response()->json([
          'success' => true,
          'message' => 'Rekening bank berhasil diperbarui',
          'data' => [
            'id' => $bankAccount->id,
            'bank_name' => $bankAccount->bank_name,
            'account_number' => $bankAccount->account_number,
            'account_holder_name' => $bankAccount->account_holder_name,
            'is_active' => $bankAccount->is_active,
            'is_primary' => $bankAccount->is_primary,
            'description' => $bankAccount->description,
          ],
        ], 200);
      } catch (\Exception $e) {
        DB::rollBack();
        throw $e;
      }
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal memperbarui rekening bank',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Delete member bank account
   *
   * @param int $id
   * @return JsonResponse
   */
  public function destroy(int $id): JsonResponse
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

      $bankAccount = $member->memberBankAccounts()
        ->find($id);

      if (!$bankAccount) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening bank tidak ditemukan',
        ], 404);
      }

      // Check if this is the only active account
      $activeAccountsCount = $member->memberBankAccounts()
        ->where('is_active', true)
        ->count();

      if ($activeAccountsCount <= 1 && $bankAccount->is_active) {
        return response()->json([
          'success' => false,
          'message' => 'Tidak dapat menghapus rekening bank terakhir yang aktif',
        ], 422);
      }

      // Check if this account is being used in withdrawal requests
      $hasWithdrawals = \App\Models\SavingWithdrawal::where('member_bank_account_id', $id)
        ->whereIn('status', ['requested', 'approved'])
        ->exists();

      if ($hasWithdrawals) {
        return response()->json([
          'success' => false,
          'message' => 'Tidak dapat menghapus rekening bank yang sedang digunakan dalam permintaan penarikan',
        ], 422);
      }

      $bankAccount->delete();

      return response()->json([
        'success' => true,
        'message' => 'Rekening bank berhasil dihapus',
        'data' => [
          'id' => $bankAccount->id,
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal menghapus rekening bank',
        'error' => $e->getMessage(),
      ], 500);
    }
  }
}
