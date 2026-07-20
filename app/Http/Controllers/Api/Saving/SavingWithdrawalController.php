<?php

namespace App\Http\Controllers\Api\Saving;

use App\Http\Controllers\Controller;
use App\Models\SavingWithdrawal;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SavingWithdrawalController extends Controller
{
    use ApiResponse;

    /**
     * Get list of saving withdrawal requests
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $perPage = $request->get('per_page', 15);
            $status = $request->get('status');

            $query = $member->savingWithdrawals()
                ->with([
                    'savingAccount.savingType',
                    'memberBankAccount',
                ])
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
                    'created_at' => $withdrawal->created_at?->toISOString(),
                    'updated_at' => $withdrawal->updated_at?->toISOString(),
                ];
            });

            return $this->paginatedSuccessResponse(
                [
                    'withdrawals' => $formattedWithdrawals,
                ],
                $withdrawals,
                'Daftar permintaan penarikan berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar permintaan penarikan', $e);
        }
    }

    /**
     * Get saving withdrawal detail by ID
     */
    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $withdrawal = $member->savingWithdrawals()
                ->with([
                    'savingAccount.savingType',
                    'memberBankAccount',
                    'approvedBy',
                    'disbursedBy',
                ])
                ->find($id);

            if (! $withdrawal) {
                return $this->notFoundResponse('Permintaan penarikan tidak ditemukan', 'saving.withdrawal_not_found');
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
                'created_at' => $withdrawal->created_at?->toISOString(),
                'updated_at' => $withdrawal->updated_at?->toISOString(),
            ];

            return $this->successResponse($data, 'Detail permintaan penarikan berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail permintaan penarikan', $e);
        }
    }

    /**
     * Create new saving withdrawal request
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $validator = Validator::make($request->all(), [
                'saving_account_id' => 'required|integer|exists:saving_accounts,id',
                'amount' => 'required|numeric|min:1',
                'reason' => 'nullable|string|max:500',
                'member_bank_account_id' => 'required|integer|exists:member_bank_accounts,id',
            ]);

            if ($validator->fails()) {
                return $this->validationErrorResponse($validator->errors()->toArray(), 'Validasi gagal');
            }

            // Verify saving account belongs to member
            $savingAccount = $member->savingAccounts()
                ->find($request->saving_account_id);

            if (! $savingAccount) {
                return $this->notFoundResponse(
                    'Rekening simpanan tidak ditemukan atau bukan milik Anda',
                    'saving.account_not_found',
                );
            }

            // Verify member bank account belongs to member
            $memberBankAccount = $member->memberBankAccounts()
                ->where('is_active', true)
                ->find($request->member_bank_account_id);

            if (! $memberBankAccount) {
                return $this->notFoundResponse(
                    'Rekening bank tidak ditemukan atau tidak aktif',
                    'saving.bank_account_not_found',
                );
            }

            // Check if withdrawal amount is valid
            if ($request->amount > $savingAccount->balance) {
                return $this->errorResponse(
                    'Jumlah penarikan melebihi saldo yang tersedia',
                    422,
                    null,
                    'saving.insufficient_balance',
                );
            }

            // Check minimum withdrawal amount (if any)
            $minimumWithdrawal = $savingAccount->savingType->minimum_withdrawal ?? 0;
            if ($minimumWithdrawal > 0 && $request->amount < $minimumWithdrawal) {
                return $this->errorResponse(
                    'Jumlah penarikan minimal Rp '.number_format($minimumWithdrawal, 0, ',', '.'),
                    422,
                    null,
                    'saving.minimum_withdrawal_not_met',
                );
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

                return $this->createdResponse([
                    'id' => $withdrawal->id,
                    'bank_reference_number' => $withdrawal->bank_reference_number,
                    'amount' => $withdrawal->amount,
                    'status' => $withdrawal->status,
                    'request_date' => $withdrawal->request_date->format('Y-m-d'),
                ], 'Permintaan penarikan berhasil dibuat');
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membuat permintaan penarikan', $e);
        }
    }

    /**
     * Cancel saving withdrawal request
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $withdrawal = $member->savingWithdrawals()
                ->find($id);

            if (! $withdrawal) {
                return $this->notFoundResponse('Permintaan penarikan tidak ditemukan', 'saving.withdrawal_not_found');
            }

            if ($withdrawal->status !== 'requested') {
                return $this->errorResponse(
                    'Permintaan penarikan tidak dapat dibatalkan karena sudah diproses',
                    422,
                    null,
                    'saving.withdrawal_not_cancellable',
                );
            }

            $withdrawal->update([
                'status' => 'cancelled',
                'approval_date' => now()->toDateString(),
                'approval_notes' => 'Dibatalkan oleh anggota',
            ]);

            return $this->successResponse([
                'id' => $withdrawal->id,
                'status' => $withdrawal->status,
            ], 'Permintaan penarikan berhasil dibatalkan');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membatalkan permintaan penarikan', $e);
        }
    }
}
