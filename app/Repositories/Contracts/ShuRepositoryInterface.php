<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\ShuDistribution;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ShuRepositoryInterface
{
    /**
     * @param  array{status?: string|null, year?: int|null, per_page?: int}  $filters
     */
    public function paginateByMember(int $memberId, int $cooperativeId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findByMember(int $memberId, int $cooperativeId, int $distributionId): ?ShuDistribution;

    /**
     * @return array{
     *     total_jasa_modal: int,
     *     total_jasa_usaha: int,
     *     total_amount: int,
     *     total_distributions: int,
     *     by_status: array{pending: int, approved: int, paid: int},
     *     by_year: array<string, array{count: int, total_amount: int, jasa_modal: int, jasa_usaha: int}>
     * }
     */
    public function summaryForMember(int $memberId, int $cooperativeId): array;
}
