<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\MemberBankAccountOperationException;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Repositories\Contracts\MemberBankAccountRepositoryInterface;
use Illuminate\Support\Facades\DB;

class MemberBankAccountService
{
    public function __construct(
        private readonly MemberBankAccountRepositoryInterface $memberBankAccountRepository,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(Member $member, array $data): MemberBankAccount
    {
        $data['is_active'] = $data['is_active'] ?? true;
        $data['is_primary'] = $data['is_primary'] ?? false;

        $this->assertPrimaryIsActive($data);

        return DB::transaction(function () use ($member, $data) {
            $this->memberBankAccountRepository->lockMember((int) $member->id);

            if ($this->memberBankAccountRepository->existsDuplicate(
                (int) $member->id,
                (string) $data['bank_name'],
                (string) $data['account_number'],
            )) {
                throw MemberBankAccountOperationException::unprocessable(
                    'Rekening bank dengan nomor tersebut sudah terdaftar',
                    'member_bank_account.duplicate',
                );
            }

            if ($data['is_primary']) {
                $this->memberBankAccountRepository->unsetPrimary((int) $member->id);
            }

            return $this->memberBankAccountRepository->createForMember((int) $member->id, $data);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Member $member, int $bankAccountId, array $data): MemberBankAccount
    {
        return DB::transaction(function () use ($member, $bankAccountId, $data) {
            $this->memberBankAccountRepository->lockMember((int) $member->id);
            $bankAccount = $this->findOwned((int) $member->id, $bankAccountId, lockForUpdate: true);

            $bankName = (string) ($data['bank_name'] ?? $bankAccount->bank_name);
            $accountNumber = (string) ($data['account_number'] ?? $bankAccount->account_number);

            if ($this->memberBankAccountRepository->existsDuplicate(
                (int) $member->id,
                $bankName,
                $accountNumber,
                $bankAccountId,
            )) {
                throw MemberBankAccountOperationException::unprocessable(
                    'Rekening bank dengan nomor tersebut sudah terdaftar',
                    'member_bank_account.duplicate',
                );
            }

            $changesDestination = $bankName !== (string) $bankAccount->bank_name
                || $accountNumber !== (string) $bankAccount->account_number
                || (string) ($data['account_holder_name'] ?? $bankAccount->account_holder_name) !== (string) $bankAccount->account_holder_name;

            if ($changesDestination && $this->memberBankAccountRepository->isAwaitingTransfer($bankAccountId)) {
                throw MemberBankAccountOperationException::unprocessable(
                    'Rekening sedang menunggu transfer penarikan atau pencairan pinjaman, sehingga belum bisa diubah',
                    'member_bank_account.in_use',
                );
            }

            $targetIsActive = (bool) ($data['is_active'] ?? $bankAccount->is_active);
            $targetIsPrimary = (bool) ($data['is_primary'] ?? $bankAccount->is_primary);

            if (! $targetIsActive && ($data['is_primary'] ?? false)) {
                throw MemberBankAccountOperationException::unprocessable(
                    'Rekening tidak aktif tidak dapat dijadikan rekening utama',
                    'member_bank_account.primary_must_be_active',
                );
            }

            if (! $targetIsActive && $targetIsPrimary) {
                $data['is_primary'] = false;
                $targetIsPrimary = false;
            }

            if ($targetIsPrimary) {
                $this->memberBankAccountRepository->unsetPrimary((int) $member->id, $bankAccountId);
            }

            return $this->memberBankAccountRepository->update($bankAccount, $data);
        });
    }

    public function destroy(Member $member, int $bankAccountId): MemberBankAccount
    {
        return DB::transaction(function () use ($member, $bankAccountId) {
            $this->memberBankAccountRepository->lockMember((int) $member->id);
            $bankAccount = $this->findOwned((int) $member->id, $bankAccountId, lockForUpdate: true);

            if ($bankAccount->is_active && $this->memberBankAccountRepository->countActive((int) $member->id) <= 1) {
                throw MemberBankAccountOperationException::unprocessable(
                    'Tidak dapat menghapus rekening bank terakhir yang aktif',
                    'member_bank_account.last_active',
                );
            }

            if ($this->memberBankAccountRepository->isAwaitingTransfer($bankAccountId)) {
                throw MemberBankAccountOperationException::unprocessable(
                    'Tidak dapat menghapus rekening bank yang sedang menunggu transfer penarikan atau pencairan pinjaman',
                    'member_bank_account.in_use',
                );
            }

            $this->memberBankAccountRepository->delete($bankAccount);

            return $bankAccount;
        });
    }

    private function findOwned(int $memberId, int $bankAccountId, bool $lockForUpdate = false): MemberBankAccount
    {
        $bankAccount = $this->memberBankAccountRepository->findByMember($memberId, $bankAccountId, $lockForUpdate);

        if (! $bankAccount) {
            throw MemberBankAccountOperationException::notFound();
        }

        return $bankAccount;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertPrimaryIsActive(array $data): void
    {
        if (($data['is_primary'] ?? false) && ! ($data['is_active'] ?? true)) {
            throw MemberBankAccountOperationException::unprocessable(
                'Rekening tidak aktif tidak dapat dijadikan rekening utama',
                'member_bank_account.primary_must_be_active',
            );
        }
    }
}
