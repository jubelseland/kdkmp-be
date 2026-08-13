<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ReportRepositoryInterface
{
    /**
     * @return array{total: int, male: int, female: int}
     */
    public function activeMemberSummary(int $cooperativeId): array;

    /**
     * @return array{total: float, by_type: array<int, array{id: int, code: string, name: string, total_balance: float}>}
     */
    public function savingsSummary(int $cooperativeId): array;

    /**
     * @param  array{type?: string|null, status?: string|null, date_from?: string|null, date_to?: string|null}  $filters
     */
    public function paginateMemberTransactions(
        int $memberId,
        int $cooperativeId,
        array $filters,
        int $perPage = 15,
    ): LengthAwarePaginator;
}
