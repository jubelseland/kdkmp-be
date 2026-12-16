<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Loan;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\SavingWithdrawal;
use App\Repositories\Contracts\MemberBankAccountRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class MemberBankAccountRepository implements MemberBankAccountRepositoryInterface
{
    public function paginateByMember(int $memberId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = MemberBankAccount::query()
            ->where('member_id', $memberId)
            ->orderByDesc('is_primary')
            ->orderByDesc('is_active')
            ->orderByDesc('created_at');

        $status = $filters['status'] ?? null;
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->paginate($perPage);
    }

    public function findByMember(int $memberId, int $bankAccountId, bool $lockForUpdate = false): ?MemberBankAccount
    {
        $query = MemberBankAccount::query()
            ->where('member_id', $memberId)
            ->whereKey($bankAccountId);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function lockMember(int $memberId): Member
    {
        return Member::query()->lockForUpdate()->findOrFail($memberId);
    }

    public function unsetPrimary(int $memberId, ?int $exceptBankAccountId = null): void
    {
        MemberBankAccount::query()
            ->where('member_id', $memberId)
            ->where('is_primary', true)
            ->when($exceptBankAccountId !== null, fn ($query) => $query->whereKeyNot($exceptBankAccountId))
            ->update(['is_primary' => false]);
    }

    public function existsDuplicate(int $memberId, string $bankName, string $accountNumber, ?int $exceptId = null): bool
    {
        return MemberBankAccount::query()
            ->where('member_id', $memberId)
            ->where('bank_name', $bankName)
            ->where('account_number', $accountNumber)
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();
    }

    public function countActive(int $memberId): int
    {
        return MemberBankAccount::query()
            ->where('member_id', $memberId)
            ->where('is_active', true)
            ->count();
    }

    public function isAwaitingTransfer(int $bankAccountId): bool
    {
        // Penarikan yang belum ditransfer, atau pinjaman yang belum dicairkan.
        return SavingWithdrawal::query()
            ->where('member_bank_account_id', $bankAccountId)
            ->whereIn('status', ['requested', 'approved'])
            ->exists()
            || Loan::query()
                ->where('member_bank_account_id', $bankAccountId)
                ->whereIn('status', ['pending', 'approved'])
                ->exists();
    }

    public function createForMember(int $memberId, array $data): MemberBankAccount
    {
        return MemberBankAccount::query()->create([
            'member_id' => $memberId,
            ...$data,
        ]);
    }

    public function update(MemberBankAccount $bankAccount, array $data): MemberBankAccount
    {
        $bankAccount->update($data);

        return $bankAccount->refresh();
    }

    public function delete(MemberBankAccount $bankAccount): void
    {
        $bankAccount->delete();
    }
}
