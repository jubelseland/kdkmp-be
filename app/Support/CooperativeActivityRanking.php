<?php

namespace App\Support;

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CooperativeActivityRanking
{
    public const DEFAULT_LIMIT = 10;

    /**
     * @return Collection<int, array{id: int, name: string, value: float|int}>
     */
    public function topByActiveMembers(
        ?CooperativeType $type = null,
        ?int $districtId = null,
        int $limit = self::DEFAULT_LIMIT,
    ): Collection {
        return $this->mapRows(
            $this->baseQuery($type, $districtId)
                ->withCount([
                    'members as metric_value' => fn (Builder $query) => $query->where('membership_status', 'active'),
                ])
                ->orderByDesc('metric_value')
                ->limit($limit)
                ->get(['id', 'name']),
            asInteger: true,
        );
    }

    /**
     * @return Collection<int, array{id: int, name: string, value: float|int}>
     */
    public function topBySavingsBalance(
        ?CooperativeType $type = null,
        ?int $districtId = null,
        int $limit = self::DEFAULT_LIMIT,
    ): Collection {
        $query = $this->baseQuery($type, $districtId)
            ->select('cooperatives.id', 'cooperatives.name')
            ->selectRaw(
                'COALESCE((
                    SELECT SUM(saving_accounts.balance)
                    FROM saving_accounts
                    INNER JOIN saving_types ON saving_types.id = saving_accounts.saving_type_id
                        AND saving_types.deleted_at IS NULL
                    WHERE saving_accounts.cooperative_id = cooperatives.id
                        AND saving_accounts.deleted_at IS NULL
                        AND (
                            saving_types.name LIKE ?
                            OR saving_types.name LIKE ?
                            OR saving_types.name LIKE ?
                        )
                ), 0) as metric_value',
                ['%pokok%', '%wajib%', '%sukarela%'],
            )
            ->orderByDesc('metric_value')
            ->limit($limit);

        return $this->mapRows($query->get(), asInteger: false);
    }

    /**
     * @return Collection<int, array{id: int, name: string, value: float|int}>
     */
    public function topByLoanPortfolio(
        ?CooperativeType $type = null,
        ?int $districtId = null,
        int $limit = self::DEFAULT_LIMIT,
    ): Collection {
        $query = $this->baseQuery($type, $districtId)
            ->select('cooperatives.id', 'cooperatives.name')
            ->selectRaw(
                'COALESCE((
                    SELECT SUM(loans.total_loan_amount)
                    FROM loans
                    WHERE loans.cooperative_id = cooperatives.id
                        AND loans.deleted_at IS NULL
                        AND loans.status IN (?, ?, ?)
                ), 0) as metric_value',
                ['active', 'overdue', 'defaulted'],
            )
            ->orderByDesc('metric_value')
            ->limit($limit);

        return $this->mapRows($query->get(), asInteger: false);
    }

    /**
     * @return Collection<int, array{id: int, name: string, value: float|int}>
     */
    public function topByPosRevenue(
        ?CooperativeType $type = null,
        ?int $districtId = null,
        int $limit = self::DEFAULT_LIMIT,
    ): Collection {
        $query = $this->baseQuery($type, $districtId)
            ->select('cooperatives.id', 'cooperatives.name')
            ->selectRaw(
                'COALESCE((
                    SELECT SUM(pos_transactions.total_amount)
                    FROM pos_transactions
                    WHERE pos_transactions.cooperative_id = cooperatives.id
                        AND pos_transactions.deleted_at IS NULL
                        AND pos_transactions.status = ?
                ), 0) as metric_value',
                ['completed'],
            )
            ->orderByDesc('metric_value')
            ->limit($limit);

        return $this->mapRows($query->get(), asInteger: false);
    }

    /**
     * @return Collection<int, array{id: int, name: string, value: float|int}>
     */
    public function topByMarketplaceRevenue(
        ?CooperativeType $type = null,
        ?int $districtId = null,
        int $limit = self::DEFAULT_LIMIT,
    ): Collection {
        $query = $this->baseQuery($type, $districtId)
            ->select('cooperatives.id', 'cooperatives.name')
            ->selectRaw(
                'COALESCE((
                    SELECT SUM(orders.total_amount)
                    FROM orders
                    WHERE orders.cooperative_id = cooperatives.id
                        AND orders.deleted_at IS NULL
                        AND orders.status = ?
                ), 0) as metric_value',
                ['completed'],
            )
            ->orderByDesc('metric_value')
            ->limit($limit);

        return $this->mapRows($query->get(), asInteger: false);
    }

    private function baseQuery(?CooperativeType $type, ?int $districtId): Builder
    {
        return Cooperative::query()
            ->when(
                $type !== null,
                fn (Builder $query) => $query->where('type', $type->value),
            )
            ->when(
                $districtId !== null,
                fn (Builder $query) => $query->whereHas(
                    'village',
                    fn (Builder $villageQuery) => $villageQuery->where('district_id', $districtId),
                ),
            );
    }

    /**
     * @param  Collection<int, Cooperative>  $rows
     * @return Collection<int, array{id: int, name: string, value: float|int}>
     */
    private function mapRows(Collection $rows, bool $asInteger): Collection
    {
        return $rows
            ->map(function (Cooperative $cooperative) use ($asInteger): array {
                $raw = $cooperative->metric_value ?? 0;

                return [
                    'id' => (int) $cooperative->id,
                    'name' => (string) $cooperative->name,
                    'value' => $asInteger ? (int) $raw : round((float) $raw, 2),
                ];
            })
            ->values();
    }
}
