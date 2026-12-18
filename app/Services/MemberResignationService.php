<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\MemberResignationOperationException;
use App\Helpers\NumberGenerator;
use App\Models\Loan;
use App\Models\Member;
use App\Models\MemberResignation;
use App\Models\ProgramAccount;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingWithdrawal;
use App\Repositories\Contracts\MemberResignationRepositoryInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MemberResignationService
{
    public function __construct(
        private readonly MemberResignationRepositoryInterface $resignationRepository,
    ) {}

    public function store(Member $member, array $data): MemberResignation
    {
        $maxRetries = 3;
        $retryCount = 0;

        while ($retryCount < $maxRetries) {
            try {
                $resignation = DB::transaction(function () use ($member, $data) {
                    $lockedMember = $this->resignationRepository->lockMember((int) $member->id);

                    $this->assertCanRequest($lockedMember);

                    return $this->resignationRepository->createForMember($lockedMember, $data);
                });

                NotificationService::notifyAdminsMemberResignationRequested($member, $resignation);

                return $resignation;
            } catch (QueryException $e) {
                if ($e->getCode() == 23000 && str_contains($e->getMessage(), 'Duplicate entry')) {
                    $retryCount++;
                    if ($retryCount >= $maxRetries) {
                        throw MemberResignationOperationException::unprocessable(
                            'Gagal membuat pengajuan pengunduran diri setelah beberapa percobaan. Silakan coba lagi.',
                            'resignation.number_conflict',
                        );
                    }

                    usleep(100000 * $retryCount);

                    continue;
                }

                throw $e;
            }
        }

        throw MemberResignationOperationException::unprocessable(
            'Gagal membuat pengajuan pengunduran diri',
            'resignation.create_failed',
        );
    }

    /**
     * Syarat yang sama untuk pengajuan dari API maupun panel.
     */
    public function assertCanRequest(Member $member): void
    {
        if ($member->membership_status === 'resigned') {
            throw MemberResignationOperationException::badRequest(
                'Anda sudah mengundurkan diri',
                'resignation.already_resigned',
            );
        }

        if ($this->resignationRepository->hasPending((int) $member->id)) {
            throw MemberResignationOperationException::badRequest(
                'Anda masih memiliki pengajuan pengunduran diri yang sedang diproses',
                'resignation.pending_exists',
            );
        }

        $this->assertNoOutstandingLoan((int) $member->id);
        app(MemberCreditService::class)->assertNoOutstandingReceivable((int) $member->id);
    }

    public function cancel(Member $member, int $resignationId): void
    {
        DB::transaction(function () use ($member, $resignationId) {
            $this->resignationRepository->lockMember((int) $member->id);
            $resignation = $this->resignationRepository->findPendingByMember(
                (int) $member->id,
                $resignationId,
                lockForUpdate: true,
            );

            if (! $resignation) {
                throw MemberResignationOperationException::notFound(
                    'Pengajuan pengunduran diri tidak ditemukan atau tidak dapat dibatalkan',
                );
            }

            $this->resignationRepository->delete($resignation);
        });
    }

    /**
     * Preview saldo simpanan yang akan ditarik dan tagihan yang akan dibatalkan saat approve.
     *
     * @return array{items: list<array{name: string, balance: float}>, total: float, unpaid_obligations: float}
     */
    public function getWithdrawalPreview(MemberResignation $resignation): array
    {
        $member = $resignation->member;

        if (! $member) {
            return ['items' => [], 'total' => 0.0, 'unpaid_obligations' => 0.0];
        }

        $items = $this->fundedSavingAccounts($member)
            ->map(fn (SavingAccount $account): array => [
                'name' => (string) $account->savingType?->name,
                'balance' => (float) $account->balance,
            ])
            ->values()
            ->all();

        return [
            'items' => $items,
            'total' => (float) array_sum(array_column($items, 'balance')),
            'unpaid_obligations' => (float) SavingObligation::query()
                ->where('member_id', $member->id)
                ->where('status', '!=', 'paid')
                ->sum('remaining_amount'),
        ];
    }

    /**
     * Approve member resignation and create withdrawal transactions.
     */
    public function approve(MemberResignation $resignation, int $approvedBy, ?string $notes = null): void
    {
        DB::transaction(function () use ($resignation, $approvedBy, $notes) {
            $this->resignationRepository->lockMember((int) $resignation->member_id);

            if (MemberResignation::query()->whereKey($resignation->getKey())->lockForUpdate()->value('status') !== 'pending') {
                throw MemberResignationOperationException::unprocessable(
                    'Pengajuan pengunduran diri sudah diproses.',
                    'resignation.already_processed',
                );
            }

            $this->assertNoOutstandingLoan((int) $resignation->member_id);
            app(MemberCreditService::class)->assertNoOutstandingReceivable((int) $resignation->member_id);
            $this->assertNoUnsettledSavings((int) $resignation->member_id);

            $resignation->update([
                'status' => 'approved',
                'approval_date' => now(),
                'approved_by' => $approvedBy,
                'approval_notes' => $notes,
                'resign_date' => now(),
            ]);

            $member = $resignation->member;
            $member->update([
                'membership_status' => 'resigned',
                'resign_date' => now(),
            ]);

            // Saldo dikembalikan lewat penarikan yang sudah disetujui, sehingga pengurus
            // mencairkannya (tunai atau transfer) dari menu Penarikan Simpanan.
            $bankAccountId = $member->bankAccounts()->where('is_active', true)->orderByDesc('is_primary')->value('id');

            SavingWithdrawal::withoutEvents(function () use ($member, $approvedBy, $bankAccountId): void {
                foreach ($this->fundedSavingAccounts($member, lockForUpdate: true) as $savingAccount) {
                    SavingWithdrawal::create([
                        'cooperative_id' => $member->cooperative_id,
                        'member_id' => $member->id,
                        'saving_account_id' => $savingAccount->id,
                        // Event model dimatikan agar anggota tidak menerima pemberitahuan "permintaan penarikan".
                        'bank_reference_number' => NumberGenerator::generateWithdrawalBankReference((int) $member->cooperative_id),
                        'amount' => $savingAccount->balance,
                        'reason' => SavingWithdrawal::RESIGNATION_REASON,
                        'member_bank_account_id' => $bankAccountId,
                        'status' => 'approved',
                        'request_date' => now()->toDateString(),
                        'approval_date' => now()->toDateString(),
                        'approved_by' => $approvedBy,
                        'approval_notes' => 'Disetujui otomatis bersama pengunduran diri',
                    ]);
                }
            });

            $this->cancelUnpaidObligations((int) $member->id);

            NotificationService::notifyMemberResignationApproved($member, $resignation);
        });
    }

    /**
     * Uang yang masih bergerak harus selesai dulu, supaya tidak ada saldo yang tertinggal
     * atau masuk ke rekening setelah anggota keluar.
     */
    private function assertNoUnsettledSavings(int $memberId): void
    {
        $ownedByMember = fn ($accounts) => $accounts->where('member_id', $memberId);

        $hasPending = SavingTransaction::query()
            ->where('confirmation_status', 'pending')
            ->whereHas('savingAccount', $ownedByMember)
            ->exists()
            || SavingWithdrawal::query()
                ->whereIn('status', ['requested', 'approved'])
                ->whereHas('savingAccount', $ownedByMember)
                ->exists();

        if ($hasPending) {
            throw MemberResignationOperationException::unprocessable(
                'Pengunduran diri belum dapat diproses karena masih ada setoran atau penarikan simpanan yang menunggu. Konfirmasi atau tolak terlebih dahulu.',
                'resignation.has_pending_saving',
            );
        }

        $hasProgramFunds = ProgramAccount::query()
            ->where('member_id', $memberId)
            ->whereNotIn('status', ['booking_completed', 'cancelled'])
            ->where(fn ($query) => $query
                ->where('balance', '>', 0)
                ->orWhereHas('programTransactions', fn ($transactions) => $transactions->where('confirmation_status', 'pending')))
            ->exists();

        if ($hasProgramFunds) {
            throw MemberResignationOperationException::unprocessable(
                'Pengunduran diri belum dapat diproses karena masih ada tabungan program yang berjalan. Selesaikan atau batalkan programnya terlebih dahulu.',
                'resignation.has_program_balance',
            );
        }
    }

    /**
     * Tagihan yang belum dibayar dihapus. Yang sudah terlanjur dibayar sebagian ditutup sebesar
     * yang dibayar, karena riwayat pembayarannya tidak boleh hilang.
     */
    private function cancelUnpaidObligations(int $memberId): void
    {
        $obligations = SavingObligation::query()
            ->where('member_id', $memberId)
            ->where('status', '!=', 'paid')
            ->get();

        foreach ($obligations as $obligation) {
            if (! $obligation->isDeletionLocked()) {
                $obligation->delete();

                continue;
            }

            $obligation->update([
                'obligated_amount' => $obligation->paid_amount,
                'remaining_amount' => 0,
                'status' => 'paid',
                'paid_off_date' => now(),
            ]);
        }
    }

    /**
     * @return Collection<int, SavingAccount>
     */
    private function fundedSavingAccounts(Member $member, bool $lockForUpdate = false): Collection
    {
        return SavingAccount::query()
            ->with('savingType')
            ->where('member_id', $member->id)
            ->where('cooperative_id', $member->cooperative_id)
            ->where('balance', '>', 0)
            ->orderBy('saving_type_id')
            ->when($lockForUpdate, fn ($query) => $query->lockForUpdate())
            ->get();
    }

    /**
     * Pinjaman yang masih diproses atau belum lunas harus diselesaikan sebelum anggota keluar.
     * Pinjaman aktif yang semua angsurannya lunas dianggap selesai.
     */
    private function assertNoOutstandingLoan(int $memberId): void
    {
        $hasOutstandingLoan = Loan::query()
            ->where('member_id', $memberId)
            ->where(function ($query): void {
                $query->whereIn('status', ['pending', 'approved', 'defaulted'])
                    ->orWhere(function ($active): void {
                        $active->where('status', 'active')
                            ->where(function ($unpaid): void {
                                $unpaid->whereDoesntHave('loanSchedules')
                                    ->orWhereHas('loanSchedules', fn ($schedules) => $schedules->where('status', '!=', 'paid'));
                            });
                    });
            })
            ->exists();

        if ($hasOutstandingLoan) {
            throw MemberResignationOperationException::unprocessable(
                'Pengunduran diri belum dapat diproses karena masih ada pengajuan atau pinjaman yang belum lunas.',
                'resignation.has_loan',
            );
        }
    }

    private function pokokWajibSavingTypes(int $cooperativeId)
    {
        return SavingType::where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('code', 'like', '%POKOK%')
                    ->orWhere('code', 'like', '%WAJIB%')
                    ->orWhere('name', 'like', '%pokok%')
                    ->orWhere('name', 'like', '%wajib%');
            })
            ->get();
    }

    /**
     * Reject member resignation.
     */
    public function reject(MemberResignation $resignation, int $rejectedBy, ?string $notes = null): void
    {
        $resignation->update([
            'status' => 'rejected',
            'approval_date' => now(),
            'approved_by' => $rejectedBy,
            'approval_notes' => $notes,
        ]);

        $member = $resignation->member;
        NotificationService::notifyMemberResignationRejected($member, $resignation);
    }
}
