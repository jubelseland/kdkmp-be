<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\ProgramAccount;
use App\Models\ProgramObligation;
use App\Models\ProgramPackage;
use App\Models\ProgramTransaction;
use App\Models\ProgramType;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ProgramRepositoryInterface
{
    public function paginateTypes(int $perPage = 15): LengthAwarePaginator;

    public function findActiveType(int $id): ?ProgramType;

    /**
     * @param  array{program_type_id?: int|null, search?: string|null}  $filters
     */
    public function paginatePackages(int $cooperativeId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findActivePackage(int $cooperativeId, int $id, bool $withVariants = false): ?ProgramPackage;

    /**
     * @param  array{status?: string|null, program_package_id?: int|null}  $filters
     */
    public function paginateAccounts(
        int $memberId,
        int $cooperativeId,
        array $filters = [],
        int $perPage = 15,
    ): LengthAwarePaginator;

    public function findAccountForMember(
        int $accountId,
        int $memberId,
        int $cooperativeId,
        string $context = 'show',
    ): ?ProgramAccount;

    /**
     * @param  array{
     *     transaction_type?: string|null,
     *     confirmation_status?: string|null,
     *     start_date?: string|null,
     *     end_date?: string|null,
     *     search?: string|null
     * }  $filters
     */
    public function paginateAccountTransactions(
        int $accountId,
        array $filters = [],
        int $perPage = 15,
    ): LengthAwarePaginator;

    /**
     * @return array{
     *     total_deposits: float,
     *     total_withdrawals: float,
     *     total_booking: float,
     *     total_refund: float,
     *     pending_count: int
     * }
     */
    public function transactionSummary(int $accountId): array;

    public function findAccountTransaction(int $accountId, int $transactionId): ?ProgramTransaction;

    /**
     * @param  array{
     *     status?: string|null,
     *     period_year?: int|null,
     *     period_month?: int|null
     * }  $filters
     */
    public function paginateAccountObligations(
        int $accountId,
        array $filters = [],
        int $perPage = 15,
    ): LengthAwarePaginator;

    /**
     * @return array{
     *     total: int,
     *     paid: int,
     *     pending: int,
     *     overdue: int,
     *     total_obligated: float,
     *     total_paid: float,
     *     total_remaining: float
     * }
     */
    public function obligationSummary(int $accountId): array;

    public function findAccountObligation(int $accountId, int $obligationId): ?ProgramObligation;

    public function findAccountObligationForUpdate(int $accountId, int $obligationId): ?ProgramObligation;

    public function lockAccountById(int $accountId): ProgramAccount;

    public function sumCoveredObligationAmount(int $obligationId): float;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createTransaction(array $data): ProgramTransaction;

    public function findCurrentObligation(int $accountId, int $year, int $month): ?ProgramObligation;

    public function findNextOpenObligation(int $accountId): ?ProgramObligation;
}
