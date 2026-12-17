<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\MemberResignationOperationException;
use App\Helpers\NumberGenerator;
use App\Models\Loan;
use App\Models\Member;
use App\Models\MemberResignation;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Repositories\Contracts\MemberResignationRepositoryInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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

                    if ($lockedMember->membership_status === 'resigned') {
                        throw MemberResignationOperationException::badRequest(
                            'Anda sudah mengundurkan diri',
                            'resignation.already_resigned',
                        );
                    }

                    if ($this->resignationRepository->hasPending((int) $lockedMember->id)) {
                        throw MemberResignationOperationException::badRequest(
                            'Anda masih memiliki pengajuan pengunduran diri yang sedang diproses',
                            'resignation.pending_exists',
                        );
                    }

                    $this->assertNoOutstandingLoan((int) $lockedMember->id);
                    app(MemberCreditService::class)->assertNoOutstandingReceivable((int) $lockedMember->id);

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
     * Preview saldo simpanan pokok/wajib yang akan ditarik saat approve.
     *
     * @return array{items: list<array{name: string, balance: float}>, total: float}
     */
    public function getWithdrawalPreview(MemberResignation $resignation): array
    {
        $member = $resignation->member;
        $items = [];
        $total = 0.0;

        if (! $member) {
            return ['items' => [], 'total' => 0.0];
        }

        $savingTypes = $this->pokokWajibSavingTypes((int) $member->cooperative_id);

        foreach ($savingTypes as $savingType) {
            $savingAccount = SavingAccount::query()
                ->where('member_id', $member->id)
                ->where('saving_type_id', $savingType->id)
                ->where('cooperative_id', $member->cooperative_id)
                ->first();

            $balance = (float) ($savingAccount?->balance ?? 0);

            $items[] = [
                'name' => $savingType->name,
                'balance' => $balance,
            ];

            if ($balance > 0) {
                $total += $balance;
            }
        }

        return [
            'items' => $items,
            'total' => $total,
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

            $savingTypes = $this->pokokWajibSavingTypes((int) $member->cooperative_id);

            $cashPaymentMethod = PaymentMethod::where('cooperative_id', $member->cooperative_id)
                ->where('type', 'cash')
                ->where('is_active', true)
                ->first();

            if (! $cashPaymentMethod) {
                Log::warning("No cash payment method found for cooperative {$member->cooperative_id}");
                $cashPaymentMethod = PaymentMethod::where('cooperative_id', $member->cooperative_id)
                    ->where('is_active', true)
                    ->first();
            }

            if (! $cashPaymentMethod) {
                throw new \Exception('Tidak ada metode pembayaran yang tersedia untuk transaksi penarikan');
            }

            foreach ($savingTypes as $savingType) {
                $savingAccount = SavingAccount::where('member_id', $member->id)
                    ->where('saving_type_id', $savingType->id)
                    ->where('cooperative_id', $member->cooperative_id)
                    ->first();

                if (! $savingAccount || $savingAccount->balance <= 0) {
                    Log::info("Skipping withdrawal for saving type {$savingType->name} - no account or zero balance");

                    continue;
                }

                $referenceNumber = NumberGenerator::generateSavingTransactionReferenceNumber(
                    (int) $member->cooperative_id,
                );

                $transaction = SavingTransaction::create([
                    'cooperative_id' => $member->cooperative_id,
                    'saving_account_id' => $savingAccount->id,
                    'reference_number' => $referenceNumber,
                    'transaction_type' => 'penarikan',
                    'amount' => $savingAccount->balance,
                    'balance_before' => $savingAccount->balance,
                    'balance_after' => 0,
                    'payment_method_id' => $cashPaymentMethod->id,
                    'transfer_proof' => null,
                    'confirmation_status' => 'confirmed',
                    'description' => "Penarikan saldo {$savingType->name} - Pengunduran diri anggota",
                    'transaction_date' => now()->toDateString(),
                    'processed_by' => $approvedBy,
                ]);

                $savingAccount->update([
                    'balance' => 0,
                    'total_withdrawals' => $savingAccount->total_withdrawals + $transaction->amount,
                ]);

                Log::info("Created withdrawal transaction for resignation: {$referenceNumber} - Amount: {$transaction->amount}");
            }

            NotificationService::notifyMemberResignationApproved($member, $resignation);
        });
    }

    /**
     * @return Collection<int, SavingType>
     */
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
