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
     *     member_bank_account_id?: int|null,
     *     disbursement_method?: string|null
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

        $method = $data['disbursement_method'] ?? null;
        $bankAccountId = $method === 'cash' ? null : (int) ($data['member_bank_account_id'] ?? 0);

        if ($bankAccountId !== null) {
            $memberBankAccount = $this->memberBankAccountRepository->findByMember(
                (int) $member->id,
                $bankAccountId,
            );

            if (! $memberBankAccount || ! $memberBankAccount->is_active) {
                throw SavingOperationException::notFound(
                    'Rekening bank tidak ditemukan atau tidak aktif',
                    'saving.bank_account_not_found',
                );
            }
        }

        $this->assertWithdrawable($savingAccount);

        $amount = (float) $data['amount'];

        $minimumWithdrawal = (float) ($savingAccount->savingType->minimum_withdrawal ?? 0);
        if ($minimumWithdrawal > 0 && $amount < $minimumWithdrawal) {
            throw SavingOperationException::unprocessable(
                'Jumlah penarikan minimal Rp '.number_format($minimumWithdrawal, 0, ',', '.'),
                'saving.minimum_withdrawal_not_met',
            );
        }

        return DB::transaction(function () use ($member, $data, $amount, $savingAccount, $method, $bankAccountId): SavingWithdrawal {
            // Kunci rekening agar dua permintaan bersamaan tidak sama-sama lolos.
            $lockedAccount = SavingAccount::query()->lockForUpdate()->findOrFail($savingAccount->id);

            if ($amount > $lockedAccount->availableForWithdrawal()) {
                throw SavingOperationException::unprocessable(
                    'Jumlah penarikan melebihi saldo yang tersedia (sudah dikurangi penarikan yang sedang diproses)',
                    'saving.insufficient_balance',
                );
            }

            return $this->savingRepository->createWithdrawal([
                'cooperative_id' => $member->cooperative_id,
                'member_id' => $member->id,
                'saving_account_id' => (int) $data['saving_account_id'],
                'amount' => $amount,
                'reason' => $data['reason'] ?? null,
                'member_bank_account_id' => $bankAccountId,
                'disbursement_method' => $method,
                'status' => 'requested',
                'request_date' => now()->toDateString(),
            ]);
        });
    }

    /**
     * Penarikan siap cair untuk anggota yang sudah keluar. Event model dimatikan agar anggota tidak
     * menerima pemberitahuan "permintaan penarikan"; anggota sudah diberi tahu lewat proses asalnya.
     */
    public function createSettlementWithdrawal(SavingAccount $savingAccount, float $amount, string $reason, ?int $approvedById = null, ?Member $member = null): SavingWithdrawal
    {
        $member ??= Member::query()->findOrFail($savingAccount->member_id);
        $bankAccountId = $member->bankAccounts()->where('is_active', true)->orderByDesc('is_primary')->value('id');

        return SavingWithdrawal::withoutEvents(fn (): SavingWithdrawal => SavingWithdrawal::create([
            'cooperative_id' => $member->cooperative_id,
            'member_id' => $member->id,
            'saving_account_id' => $savingAccount->id,
            'bank_reference_number' => NumberGenerator::generateWithdrawalBankReference((int) $member->cooperative_id),
            'amount' => $amount,
            'reason' => $reason,
            'member_bank_account_id' => $bankAccountId,
            'status' => 'approved',
            'request_date' => now()->toDateString(),
            'approval_date' => now()->toDateString(),
            'approved_by' => $approvedById ?? Auth::id(),
            'approval_notes' => 'Disetujui otomatis bersama proses asalnya',
        ]));
    }

    private function assertWithdrawable(?SavingAccount $savingAccount): void
    {
        if ($savingAccount?->savingType?->is_withdrawable === false) {
            throw SavingOperationException::unprocessable(
                'Jenis simpanan ini tidak dapat ditarik',
                'saving.not_withdrawable',
            );
        }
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

        return DB::transaction(function () use ($withdrawal): SavingWithdrawal {
            $this->lockWithdrawal($withdrawal);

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
        });
    }

    public function approve(SavingWithdrawal $withdrawal, ?int $approvedById = null, ?string $notes = null): SavingWithdrawal
    {
        $approvedById ??= Auth::id();

        return DB::transaction(function () use ($withdrawal, $approvedById, $notes): SavingWithdrawal {
            $this->lockWithdrawal($withdrawal);

            if ($withdrawal->status !== 'requested') {
                throw new RuntimeException('Hanya penarikan berstatus requested yang dapat disetujui.');
            }

            $savingAccount = SavingAccount::query()->lockForUpdate()->find($withdrawal->saving_account_id);

            if (! $savingAccount) {
                throw new RuntimeException('Rekening simpanan tidak ditemukan.');
            }

            $this->assertWithdrawable($savingAccount);

            if ((float) $withdrawal->amount > $savingAccount->availableForWithdrawal(['approved'], $withdrawal->id)) {
                throw new RuntimeException('Jumlah penarikan melebihi saldo yang tersedia setelah dikurangi penarikan lain yang sudah disetujui.');
            }

            $withdrawal->update([
                'status' => 'approved',
                'approval_date' => now(),
                'approved_by' => $approvedById,
                'approval_notes' => $notes,
            ]);

            return $withdrawal->refresh();
        });
    }

    public function reject(SavingWithdrawal $withdrawal, string $notes, ?int $approvedById = null): SavingWithdrawal
    {
        $approvedById ??= Auth::id();

        return DB::transaction(function () use ($withdrawal, $notes, $approvedById): SavingWithdrawal {
            $this->lockWithdrawal($withdrawal);

            if ($withdrawal->isFromResignation()) {
                throw new RuntimeException('Penarikan hasil pengunduran diri tidak dapat dibatalkan, anggota sudah keluar. Cairkan saldonya.');
            }

            // Yang sudah disetujui tetapi belum dicairkan masih boleh dibatalkan pengurus.
            if (! in_array($withdrawal->status, ['requested', 'approved'], true)) {
                throw new RuntimeException('Hanya penarikan yang belum dicairkan yang dapat ditolak.');
            }

            $withdrawal->update([
                'status' => 'rejected',
                'approval_date' => now(),
                'approved_by' => $approvedById,
                'approval_notes' => $notes,
            ]);

            return $withdrawal->refresh();
        });
    }

    /**
     * Baca ulang dengan kunci baris supaya status yang diperiksa adalah status terkini.
     */
    private function lockWithdrawal(SavingWithdrawal $withdrawal): void
    {
        $locked = SavingWithdrawal::query()->lockForUpdate()->findOrFail($withdrawal->id);

        $withdrawal->setRawAttributes($locked->getAttributes(), true);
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

            if ($method === 'transfer' && $withdrawal->member_bank_account_id === null) {
                throw new RuntimeException('Penarikan ini tidak punya rekening tujuan, cairkan secara tunai.');
            }

            $amount = (float) $withdrawal->amount;
            $balanceBefore = (float) $savingAccount->balance;

            if ($balanceBefore < $amount) {
                throw new RuntimeException('Saldo tidak mencukupi untuk pencairan penarikan.');
            }

            $balanceAfter = $balanceBefore - $amount;

            $paymentMethod = PaymentMethod::query()
                ->exceptInternalMethods()
                ->where('cooperative_id', $withdrawal->cooperative_id)
                ->where('is_active', true)
                // Utamakan yang jenisnya sama dengan cara pencairan; bila tidak ada, yang tertua.
                ->orderByRaw('type = ? desc', [$method === 'cash' ? 'cash' : 'bank_transfer'])
                ->orderBy('created_at')
                ->first();

            if (! $paymentMethod) {
                throw new RuntimeException('Belum ada metode pembayaran aktif. Aktifkan satu metode pembayaran sebelum mencairkan.');
            }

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

            return $withdrawal->refresh();
        });
    }
}
