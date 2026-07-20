<?php

namespace App\Services;

use App\Exceptions\SavingOperationException;
use App\Models\Member;
use App\Models\SavingWithdrawal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SavingWithdrawalService
{
    public function create(Request $request, Member $member): SavingWithdrawal
    {
        $savingAccount = $member->savingAccounts()
            ->with('savingType')
            ->whereKey($request->integer('saving_account_id'))
            ->first();

        if (! $savingAccount) {
            throw SavingOperationException::notFound(
                'Rekening simpanan tidak ditemukan atau bukan milik Anda',
                'saving.account_not_found',
            );
        }

        $memberBankAccount = $member->memberBankAccounts()
            ->where('is_active', true)
            ->whereKey($request->integer('member_bank_account_id'))
            ->first();

        if (! $memberBankAccount) {
            throw SavingOperationException::notFound(
                'Rekening bank tidak ditemukan atau tidak aktif',
                'saving.bank_account_not_found',
            );
        }

        $amount = (float) $request->input('amount');

        if ($amount > (float) $savingAccount->balance) {
            throw SavingOperationException::unprocessable(
                'Jumlah penarikan melebihi saldo yang tersedia',
                'saving.insufficient_balance',
            );
        }

        $minimumWithdrawal = (float) ($savingAccount->savingType->minimum_withdrawal ?? 0);
        if ($minimumWithdrawal > 0 && $amount < $minimumWithdrawal) {
            throw SavingOperationException::unprocessable(
                'Jumlah penarikan minimal Rp '.number_format($minimumWithdrawal, 0, ',', '.'),
                'saving.minimum_withdrawal_not_met',
            );
        }

        return DB::transaction(function () use ($request, $member, $amount): SavingWithdrawal {
            return SavingWithdrawal::create([
                'cooperative_id' => $member->cooperative_id,
                'member_id' => $member->id,
                'saving_account_id' => $request->integer('saving_account_id'),
                'amount' => $amount,
                'reason' => $request->input('reason'),
                'member_bank_account_id' => $request->integer('member_bank_account_id'),
                'status' => 'requested',
                'request_date' => now()->toDateString(),
            ]);
        });
    }

    public function cancel(Member $member, int $withdrawalId): SavingWithdrawal
    {
        $withdrawal = $member->savingWithdrawals()->find($withdrawalId);

        if (! $withdrawal) {
            throw SavingOperationException::notFound(
                'Permintaan penarikan tidak ditemukan',
                'saving.withdrawal_not_found',
            );
        }

        if ($withdrawal->status !== 'requested') {
            throw SavingOperationException::unprocessable(
                'Permintaan penarikan tidak dapat dibatalkan karena sudah diproses',
                'saving.withdrawal_not_cancellable',
            );
        }

        $withdrawal->update([
            'status' => 'cancelled',
            'approval_date' => now()->toDateString(),
            'approval_notes' => 'Dibatalkan oleh anggota',
        ]);

        return $withdrawal->refresh();
    }
}
