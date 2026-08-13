<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Cooperative;
use App\Repositories\Contracts\CooperativeRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class CooperativeRepository implements CooperativeRepositoryInterface
{
    public function paginateActiveForRegistration(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = Cooperative::query()
            ->select('id', 'name', 'legal_number', 'address', 'phone', 'email', 'village_id', 'type')
            ->where('status', 'active')
            ->where('type', $filters['type'])
            ->orderBy('name');

        if (! empty($filters['village_id'])) {
            $query->where('village_id', $filters['village_id']);
        }

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('legal_number', 'like', '%'.$search.'%');
            });
        }

        return $query->paginate($perPage);
    }

    public function findWithLocation(int $cooperativeId): ?Cooperative
    {
        return Cooperative::query()
            ->with('village.district.regency.province')
            ->find($cooperativeId);
    }
}
