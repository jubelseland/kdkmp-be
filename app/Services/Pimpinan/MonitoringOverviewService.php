<?php

namespace App\Services\Pimpinan;

use App\Enums\MonitoringStatus;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\ReportingPeriod;
use App\Support\Pimpinan\PimpinanRequestMemo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Coverage monitoring KDKMP per triwulan + tren snapshot antar periode.
 */
class MonitoringOverviewService
{
    public function __construct(
        private readonly PeriodSnapshotService $snapshots,
    ) {}

    /**
     * @return array{
     *     period: ?array{id: int, label: string},
     *     total: int,
     *     done: int,
     *     not_reported: int,
     *     percent_done: float,
     * }
     */
    public function summary(?ReportingPeriod $period, ?int $districtId = null): array
    {
        $key = 'monitoring-summary:'.($period?->id ?? 'none').':'.($districtId ?? 'all');

        return PimpinanRequestMemo::remember($key, function () use ($period, $districtId): array {
            $total = $this->baseQuery($districtId)->count();

            if ($period === null || $total === 0) {
                return [
                    'period' => null,
                    'total' => $total,
                    'done' => 0,
                    'not_reported' => $total,
                    'percent_done' => 0.0,
                ];
            }

            $cooperativeIds = $this->baseQuery($districtId)->pluck('id');
            $done = $this->doneCount($cooperativeIds, $period);

            return [
                'period' => [
                    'id' => $period->id,
                    'label' => $period->label(),
                ],
                'total' => $total,
                'done' => $done,
                'not_reported' => max(0, $total - $done),
                'percent_done' => $total > 0 ? ($done / $total) * 100 : 0.0,
            ];
        });
    }

    /**
     * Query daftar KDKMP untuk tabel monitoring (eager load lokasi).
     *
     * @return Builder<Cooperative>
     */
    public function listQuery(?int $districtId = null): Builder
    {
        return $this->baseQuery($districtId)
            ->with(['village.district'])
            ->orderBy('name');
    }

    /**
     * Status monitoring satu koperasi untuk periode tertentu.
     */
    public function statusFor(Cooperative $cooperative, ?ReportingPeriod $period): ?MonitoringStatus
    {
        if ($period === null) {
            return null;
        }

        $monitoring = $cooperative->relationLoaded('monitorings')
            ? $cooperative->monitorings->firstWhere('reporting_period_id', $period->id)
            : CooperativeMonitoring::query()
                ->where('cooperative_id', $cooperative->id)
                ->where('reporting_period_id', $period->id)
                ->first();

        return $monitoring?->status;
    }

    /**
     * Eager-load monitoring untuk satu periode agar kolom tabel tidak N+1.
     *
     * @param  Builder<Cooperative>  $query
     * @return Builder<Cooperative>
     */
    public function withPeriodMonitoring(Builder $query, ReportingPeriod $period): Builder
    {
        return $query->with([
            'monitorings' => function ($monitoringQuery) use ($period): void {
                $monitoringQuery
                    ->where('reporting_period_id', $period->id)
                    ->with(['createdBy:id,name']);
            },
        ]);
    }

    /**
     * Tren agregat dari snapshot vs triwulan sebelumnya.
     *
     * @return array{
     *     available: bool,
     *     reason: ?string,
     *     current_period: ?array{id: int, label: string},
     *     previous_period: ?array{id: int, label: string},
     *     metrics: list<array{
     *         key: string,
     *         label: string,
     *         current: float|int,
     *         previous: float|int,
     *         delta: float|int,
     *         delta_percent: ?float,
     *         direction: 'up'|'down'|'flat'
     *     }>
     * }
     */
    public function trends(?ReportingPeriod $period, ?int $districtId = null): array
    {
        $key = 'monitoring-trends:'.($period?->id ?? 'none').':'.($districtId ?? 'all');

        return PimpinanRequestMemo::remember($key, function () use ($period, $districtId): array {
            if ($period === null) {
                return [
                    'available' => false,
                    'reason' => 'no_period',
                    'current_period' => null,
                    'previous_period' => null,
                    'metrics' => [],
                ];
            }

            return $this->snapshots->trendAgainstPrevious($period, $districtId);
        });
    }

    /**
     * Coverage monitoring per kecamatan (untuk ChartWidget bar).
     *
     * @return list<array{district_id: int, district: string, total: int, done: int, percent_done: float}>
     */
    public function coverageByDistrict(?ReportingPeriod $period): array
    {
        $key = 'monitoring-coverage-by-district:'.($period?->id ?? 'none');

        return PimpinanRequestMemo::remember($key, function () use ($period): array {
            if ($period === null) {
                return [];
            }

            return app(KdkmpOverviewService::class)
                ->perDistrict()
                ->map(function (array $row) use ($period): array {
                    $summary = $this->summary($period, (int) $row['district_id']);

                    return [
                        'district_id' => (int) $row['district_id'],
                        'district' => (string) $row['district'],
                        'total' => (int) $summary['total'],
                        'done' => (int) $summary['done'],
                        'percent_done' => (float) $summary['percent_done'],
                    ];
                })
                ->filter(fn (array $row): bool => $row['total'] > 0)
                ->sortByDesc('percent_done')
                ->values()
                ->all();
        });
    }

    /**
     * Deret snapshot multi-periode untuk chart tren.
     *
     * @return array{
     *     labels: list<string>,
     *     series: array{
     *         members: list<int>,
     *         business_volume: list<float>,
     *         assets: list<float>,
     *         capital: list<float>
     *     },
     *     period_count: int,
     * }
     */
    public function metricSeries(?int $districtId = null, int $limit = 6): array
    {
        $limit = max(1, min($limit, 12));
        $key = 'monitoring-metric-series:'.($districtId ?? 'all').":{$limit}";

        return PimpinanRequestMemo::remember(
            $key,
            fn (): array => $this->snapshots->metricSeries($districtId, $limit),
        );
    }

    /**
     * @param  Collection<int, int>  $cooperativeIds
     */
    private function doneCount(Collection $cooperativeIds, ReportingPeriod $period): int
    {
        if ($cooperativeIds->isEmpty()) {
            return 0;
        }

        return CooperativeMonitoring::query()
            ->where('reporting_period_id', $period->id)
            ->where('status', MonitoringStatus::Sudah->value)
            ->whereIn('cooperative_id', $cooperativeIds)
            ->distinct()
            ->count('cooperative_id');
    }

    /**
     * @return Builder<Cooperative>
     */
    private function baseQuery(?int $districtId): Builder
    {
        $query = Cooperative::query()->kdkmp();

        if ($districtId !== null) {
            $query->whereHas('village', fn (Builder $q) => $q->where('district_id', $districtId));
        }

        return $query;
    }
}
