<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ReportRepositoryInterface
{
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
