<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Member;
use App\Models\MemberBankAccount;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface MemberBankAccountRepositoryInterface
{
    /**
     * @param  array{status?: string|null}  $filters
     */
    public function paginateByMember(int $memberId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findByMember(int $memberId, int $bankAccountId, bool $lockForUpdate = false): ?MemberBankAccount;

    public function lockMember(int $memberId): Member;

    public function unsetPrimary(int $memberId, ?int $exceptBankAccountId = null): void;

    public function existsDuplicate(int $memberId, string $bankName, string $accountNumber, ?int $exceptId = null): bool;

    public function countActive(int $memberId): int;

    public function hasActiveWithdrawals(int $bankAccountId): bool;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createForMember(int $memberId, array $data): MemberBankAccount;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(MemberBankAccount $bankAccount, array $data): MemberBankAccount;

    public function delete(MemberBankAccount $bankAccount): void;
}
