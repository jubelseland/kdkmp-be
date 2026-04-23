<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Models\MemberBankAccount;
use App\Models\SavingWithdrawal;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MemberBankAccountController extends Controller
{
    use ApiResponse;

    /**
     * Get list of member bank accounts
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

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
                    'created_at' => $account->created_at?->toISOString(),
                    'updated_at' => $account->updated_at?->toISOString(),
                ];
            });

            return $this->successResponse(
                [
                    'bank_accounts' => $formattedBankAccounts,
                ],
                'Daftar rekening bank berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($bankAccounts),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar rekening bank', $e);
        }
    }

    /**
     * Get member bank account detail by ID
     */
    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $bankAccount = $member->memberBankAccounts()
                ->find($id);

            if (! $bankAccount) {
                return $this->notFoundResponse('Rekening bank tidak ditemukan');
            }

            $data = [
                'id' => $bankAccount->id,
                'bank_name' => $bankAccount->bank_name,
                'account_number' => $bankAccount->account_number,
                'account_holder_name' => $bankAccount->account_holder_name,
                'is_active' => $bankAccount->is_active,
                'is_primary' => $bankAccount->is_primary,
                'description' => $bankAccount->description,
                'created_at' => $bankAccount->created_at?->toISOString(),
                'updated_at' => $bankAccount->updated_at?->toISOString(),
            ];

            return $this->successResponse($data, 'Detail rekening bank berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail rekening bank', $e);
        }
    }

    /**
     * Create new member bank account
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $validator = Validator::make($request->all(), [
                'bank_name' => 'required|string|max:100',
                'account_number' => 'required|string|max:50',
                'account_holder_name' => 'required|string|max:100',
                'is_active' => 'boolean',
                'is_primary' => 'boolean',
                'description' => 'nullable|string|max:255',
            ]);

            if ($validator->fails()) {
                return $this->validationErrorResponse($validator->errors()->toArray(), 'Validasi gagal');
            }

            // Check if account number already exists for this member
            $existingAccount = MemberBankAccount::where('member_id', $member->id)
                ->where('account_number', $request->account_number)
                ->where('bank_name', $request->bank_name)
                ->first();

            if ($existingAccount) {
                return $this->errorResponse('Rekening bank dengan nomor tersebut sudah terdaftar', 422);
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
                    'member_id' => $member->id,
                    'bank_name' => $request->bank_name,
                    'account_number' => $request->account_number,
                    'account_holder_name' => $request->account_holder_name,
                    'is_active' => $request->is_active ?? true,
                    'is_primary' => $request->is_primary ?? false,
                    'description' => $request->description,
                ]);

                DB::commit();

                return $this->createdResponse([
                    'id' => $bankAccount->id,
                    'bank_name' => $bankAccount->bank_name,
                    'account_number' => $bankAccount->account_number,
                    'account_holder_name' => $bankAccount->account_holder_name,
                    'is_active' => $bankAccount->is_active,
                    'is_primary' => $bankAccount->is_primary,
                    'description' => $bankAccount->description,
                ], 'Rekening bank berhasil ditambahkan');
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menambahkan rekening bank', $e);
        }
    }

    /**
     * Update member bank account
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $bankAccount = $member->memberBankAccounts()
                ->find($id);

            if (! $bankAccount) {
                return $this->notFoundResponse('Rekening bank tidak ditemukan');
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
                return $this->validationErrorResponse($validator->errors()->toArray(), 'Validasi gagal');
            }

            // Check if account number already exists for this member (excluding current account)
            if ($request->has('account_number') || $request->has('bank_name')) {
                $existingAccount = MemberBankAccount::where('member_id', $member->id)
                    ->where('id', '!=', $id)
                    ->where('account_number', $request->account_number ?? $bankAccount->account_number)
                    ->where('bank_name', $request->bank_name ?? $bankAccount->bank_name)
                    ->first();

                if ($existingAccount) {
                    return $this->errorResponse('Rekening bank dengan nomor tersebut sudah terdaftar', 422);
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
                if ($request->has('bank_name')) {
                    $updateData['bank_name'] = $request->bank_name;
                }
                if ($request->has('account_number')) {
                    $updateData['account_number'] = $request->account_number;
                }
                if ($request->has('account_holder_name')) {
                    $updateData['account_holder_name'] = $request->account_holder_name;
                }
                if ($request->has('is_active')) {
                    $updateData['is_active'] = $request->is_active;
                }
                if ($request->has('is_primary')) {
                    $updateData['is_primary'] = $request->is_primary;
                }
                if ($request->has('description')) {
                    $updateData['description'] = $request->description;
                }

                $bankAccount->update($updateData);

                DB::commit();

                return $this->successResponse([
                    'id' => $bankAccount->id,
                    'bank_name' => $bankAccount->bank_name,
                    'account_number' => $bankAccount->account_number,
                    'account_holder_name' => $bankAccount->account_holder_name,
                    'is_active' => $bankAccount->is_active,
                    'is_primary' => $bankAccount->is_primary,
                    'description' => $bankAccount->description,
                ], 'Rekening bank berhasil diperbarui');
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal memperbarui rekening bank', $e);
        }
    }

    /**
     * Delete member bank account
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $bankAccount = $member->memberBankAccounts()
                ->find($id);

            if (! $bankAccount) {
                return $this->notFoundResponse('Rekening bank tidak ditemukan');
            }

            // Check if this is the only active account
            $activeAccountsCount = $member->memberBankAccounts()
                ->where('is_active', true)
                ->count();

            if ($activeAccountsCount <= 1 && $bankAccount->is_active) {
                return $this->errorResponse('Tidak dapat menghapus rekening bank terakhir yang aktif', 422);
            }

            // Check if this account is being used in withdrawal requests
            $hasWithdrawals = SavingWithdrawal::where('member_bank_account_id', $id)
                ->whereIn('status', ['requested', 'approved'])
                ->exists();

            if ($hasWithdrawals) {
                return $this->errorResponse('Tidak dapat menghapus rekening bank yang sedang digunakan dalam permintaan penarikan', 422);
            }

            $bankAccount->delete();

            return $this->successResponse(['id' => $bankAccount->id], 'Rekening bank berhasil dihapus');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghapus rekening bank', $e);
        }
    }
}
