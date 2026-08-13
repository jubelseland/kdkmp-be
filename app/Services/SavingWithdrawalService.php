<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\SavingOperationException;
use App\Helpers\NumberGenerator;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingWithdrawal;
use App\Repositories\Contracts\MemberBankAccountRepositoryInterface;
use App\Repositories\Contracts\SavingRepositoryInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SavingWithdrawalService
{
    public function __construct(
        private readonly SavingRepositoryInterface $savingRepository,
        private readonly MemberBankAccountRepositoryInterface $memberBankAccountRepository,
    ) {}

    /**
     * @param  array{
     *     saving_account_id: int,
     *     amount: float|int|string,
     *     reason?: string|null,
     *     member_bank_account_id: int
     * }  $data
     */
    public function create(Member $member, array $data): SavingWithdrawal
    {
        $savingAccount = $this->savingRepository->findAccountByIdAndMember(
            (int) $data['saving_account_id'],
            (int) $member->id,
            (int) $member->cooperative_id,
        );

        if (! $savingAccount) {
            throw SavingOperationException::notFound(
                'Rekening simpanan tidak ditemukan atau bukan milik Anda',
                'saving.account_not_found',
            );
        }

        $memberBankAccount = $this->memberBankAccountRepository->findByMember(
            (int) $member->id,
            (int) $data['member_bank_account_id'],
        );

        if (! $memberBankAccount || ! $memberBankAccount->is_active) {
            throw SavingOperationException::notFound(
                'Rekening bank tidak ditemukan atau tidak aktif',
                'saving.bank_account_not_found',
            );
        }

        $amount = (float) $data['amount'];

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

        return DB::transaction(function () use ($member, $data, $amount): SavingWithdrawal {
            return $this->savingRepository->createWithdrawal([
                'cooperative_id' => $member->cooperative_id,
                'member_id' => $member->id,
                'saving_account_id' => (int) $data['saving_account_id'],
                'amount' => $amount,
                'reason' => $data['reason'] ?? null,
                'member_bank_account_id' => (int) $data['member_bank_account_id'],
                'status' => 'requested',
                'request_date' => now()->toDateString(),
            ]);
        });
    }

    public function cancel(Member $member, int $withdrawalId): SavingWithdrawal
    {
        $withdrawal = $this->savingRepository->findWithdrawalByIdAndMember(
            $withdrawalId,
            (int) $member->id,
        );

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

    public function approve(SavingWithdrawal $withdrawal, ?int $approvedById = null, ?string $notes = null): SavingWithdrawal
    {
        $approvedById ??= Auth::id();

        $withdrawal->refresh();

        if ($withdrawal->status !== 'requested') {
            throw new RuntimeException('Hanya penarikan berstatus requested yang dapat disetujui.');
        }

        $withdrawal->update([
            'status' => 'approved',
            'approval_date' => now(),
            'approved_by' => $approvedById,
            'approval_notes' => $notes,
        ]);

        return $withdrawal->refresh();
    }

    public function reject(SavingWithdrawal $withdrawal, string $notes, ?int $approvedById = null): SavingWithdrawal
    {
        $approvedById ??= Auth::id();

        $withdrawal->refresh();

        if ($withdrawal->status !== 'requested') {
            throw new RuntimeException('Hanya penarikan berstatus requested yang dapat ditolak.');
        }

        $withdrawal->update([
            'status' => 'rejected',
            'approval_date' => now(),
            'approved_by' => $approvedById,
            'approval_notes' => $notes,
        ]);

        return $withdrawal->refresh();
    }

    /**
     * @param  array{disbursement_method: string, disbursement_notes?: string|null}  $data
     */
    public function disburse(SavingWithdrawal $withdrawal, array $data, ?int $disbursedById = null): SavingWithdrawal
    {
        $disbursedById ??= Auth::id();
        $method = (string) ($data['disbursement_method'] ?? '');

        if (! in_array($method, ['cash', 'transfer'], true)) {
            throw new RuntimeException('Metode pencairan tidak valid.');
        }

        return DB::transaction(function () use ($withdrawal, $data, $disbursedById, $method): SavingWithdrawal {
            $withdrawal = SavingWithdrawal::query()->lockForUpdate()->findOrFail($withdrawal->id);

            if ($withdrawal->status !== 'approved') {
                throw new RuntimeException('Hanya penarikan yang sudah disetujui yang dapat dicairkan.');
            }

            $savingAccount = SavingAccount::query()->lockForUpdate()->find($withdrawal->saving_account_id);

            if (! $savingAccount) {
                throw new RuntimeException('Rekening simpanan tidak ditemukan.');
            }

            $amount = (float) $withdrawal->amount;
            $balanceBefore = (float) $savingAccount->balance;

            if ($balanceBefore < $amount) {
                throw new RuntimeException('Saldo tidak mencukupi untuk pencairan penarikan.');
            }

            $balanceAfter = $balanceBefore - $amount;

            $withdrawal->update([
                'status' => 'disbursed',
                'disbursement_date' => now(),
                'disbursed_by' => $disbursedById,
                'disbursement_method' => $method,
                'disbursement_notes' => $data['disbursement_notes'] ?? null,
            ]);

            $savingAccount->update([
                'balance' => $balanceAfter,
                'total_withdrawals' => $savingAccount->total_withdrawals + $amount,
            ]);

            $paymentMethod = PaymentMethod::query()
                ->where('cooperative_id', $withdrawal->cooperative_id)
                ->where('is_active', true)
                ->orderBy('created_at')
                ->first();

            if ($paymentMethod) {
                SavingTransaction::query()->create([
                    'reference_number' => NumberGenerator::generateSavingTransactionReferenceNumber(
                        (int) $withdrawal->cooperative_id,
                    ),
                    'transaction_type' => 'penarikan',
                    'transaction_date' => now(),
                    'amount' => $amount,
                    'saving_account_id' => $savingAccount->id,
                    'payment_method_id' => $paymentMethod->id,
                    'cooperative_id' => $withdrawal->cooperative_id,
                    'confirmation_status' => 'confirmed',
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceAfter,
                    'processed_by' => $disbursedById,
                    'description' => 'Pencairan penarikan simpanan - '.$withdrawal->bank_reference_number
                        .' [DISBURSEMENT_METHOD:'.$method.']',
                ]);
            }

            return $withdrawal->refresh();
        });
    }
}
