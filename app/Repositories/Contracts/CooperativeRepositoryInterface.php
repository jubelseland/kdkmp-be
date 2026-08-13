<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Cooperative;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface CooperativeRepositoryInterface
{
    /**
     * @param  array{type: string, village_id?: int|null, search?: string|null, per_page?: int}  $filters
     */
    public function paginateActiveForRegistration(array $filters, int $perPage = 15): LengthAwarePaginator;

    public function findWithLocation(int $cooperativeId): ?Cooperative;
}
