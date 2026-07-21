<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\ShuDistribution;
use App\Repositories\Contracts\ShuRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ShuRepository implements ShuRepositoryInterface
{
    public function paginateByMember(int $memberId, int $cooperativeId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = ShuDistribution::query()
            ->with([
                'shuPeriod:id,period_year,period_start_date,period_end_date,shu_amount,status',
            ])
            ->where('cooperative_id', $cooperativeId)
            ->where('member_id', $memberId)
            ->orderByDesc('created_at');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['year'])) {
            $year = (int) $filters['year'];
            $query->whereHas('shuPeriod', function ($q) use ($year): void {
                $q->where('period_year', $year);
            });
        }

        return $query->paginate($perPage);
    }

    public function findByMember(int $memberId, int $cooperativeId, int $distributionId): ?ShuDistribution
    {
        return ShuDistribution::query()
            ->with([
                'shuPeriod:id,period_year,period_start_date,period_end_date,shu_amount,status,notes',
            ])
            ->where('cooperative_id', $cooperativeId)
            ->where('member_id', $memberId)
            ->whereKey($distributionId)
            ->first();
    }

    public function summaryForMember(int $memberId, int $cooperativeId): array
    {
        $distributions = ShuDistribution::query()
            ->with(['shuPeriod:id,period_year'])
            ->where('cooperative_id', $cooperativeId)
            ->where('member_id', $memberId)
            ->get([
                'id',
                'shu_period_id',
                'jasa_modal_amount',
                'jasa_usaha_amount',
                'total_amount',
                'status',
            ]);

        $byYear = $distributions
            ->groupBy(fn (ShuDistribution $distribution): string => (string) ($distribution->shuPeriod?->period_year ?? 'Unknown'))
            ->map(fn ($group): array => [
                'count' => $group->count(),
                'total_amount' => (int) round((float) $group->sum('total_amount')),
                'jasa_modal' => (int) round((float) $group->sum('jasa_modal_amount')),
                'jasa_usaha' => (int) round((float) $group->sum('jasa_usaha_amount')),
            ])
            ->all();

        return [
            'total_jasa_modal' => (int) round((float) $distributions->sum('jasa_modal_amount')),
            'total_jasa_usaha' => (int) round((float) $distributions->sum('jasa_usaha_amount')),
            'total_amount' => (int) round((float) $distributions->sum('total_amount')),
            'total_distributions' => $distributions->count(),
            'by_status' => [
                'pending' => (int) round((float) $distributions->where('status', 'pending')->sum('total_amount')),
                'approved' => (int) round((float) $distributions->where('status', 'approved')->sum('total_amount')),
                'paid' => (int) round((float) $distributions->where('status', 'paid')->sum('total_amount')),
            ],
            'by_year' => $byYear,
        ];
    }
}
