<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingWithdrawal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface SavingRepositoryInterface
{
    public function getAccountsByMember(int $memberId, int $cooperativeId): Collection;

    public function findAccountByIdAndMember(int $accountId, int $memberId, int $cooperativeId): ?SavingAccount;

    public function getTotalBalance(int $memberId, int $cooperativeId): float;

    public function createDeposit(array $data): SavingTransaction;

    /**
     * @param  array{
     *     saving_account_id?: int|null,
     *     transaction_type?: string|null,
     *     flow?: string|null,
     *     confirmation_status?: string|null,
     *     date_from?: string|null,
     *     date_to?: string|null,
     *     search?: string|null
     * }  $filters
     */
    public function getPaginatedTransactions(
        int $memberId,
        int $cooperativeId,
        array $filters = [],
        int $perPage = 15,
    ): LengthAwarePaginator;

    public function findTransactionByIdAndMember(
        int $transactionId,
        int $memberId,
        int $cooperativeId,
    ): ?SavingTransaction;

    /**
     * @param  array{
     *     status?: string|null,
     *     period_year?: int|null,
     *     period_month?: int|null,
     *     saving_type_id?: int|null
     * }  $filters
     */
    public function getPaginatedObligations(
        int $memberId,
        int $cooperativeId,
        array $filters = [],
        int $perPage = 15,
    ): LengthAwarePaginator;

    public function findObligationByIdAndMember(
        int $obligationId,
        int $memberId,
        int $cooperativeId,
    ): ?SavingObligation;

    /**
     * @return Collection<int, SavingTransaction>
     */
    public function getObligationTransactions(int $obligationId): Collection;

    /**
     * @param  array{is_mandatory?: bool|null, is_withdrawable?: bool|null}  $filters
     */
    public function getPaginatedTypes(int $cooperativeId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * @param  array{status?: string|null}  $filters
     */
    public function getPaginatedWithdrawals(int $memberId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findWithdrawalByIdAndMember(int $withdrawalId, int $memberId): ?SavingWithdrawal;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createWithdrawal(array $data): SavingWithdrawal;

    public function getBalanceByType(int $memberId, int $cooperativeId): array;

    public function getMemberStatistics(int $memberId, int $cooperativeId): array;
}
