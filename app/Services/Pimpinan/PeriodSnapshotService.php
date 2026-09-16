<?php

namespace App\Services\Pimpinan;

use App\Enums\ConditionClassification;
use App\Enums\MetricSource;
use App\Enums\SystemUsageLevel;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativePeriodSnapshot;
use App\Models\Order;
use App\Models\PosTransaction;
use App\Models\ReportingPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ambil & baca snapshot triwulan KDKMP (item 2.5).
 * Periode open → dashboard tetap live; periode locked + ada snapshot → baca snapshot.
 */
class PeriodSnapshotService
{
    public function __construct(
        private readonly SystemUsageService $systemUsage,
        private readonly ConditionClassificationService $conditions,
    ) {}

    public function hasSnapshots(ReportingPeriod $period): bool
    {
        return CooperativePeriodSnapshot::query()
            ->where('reporting_period_id', $period->id)
            ->exists();
    }

    /**
     * Capture/upsert snapshot untuk semua KDKMP pada periode.
     *
     * @return int Jumlah baris yang ditulis
     */
    public function capture(ReportingPeriod $period): int
    {
        $capturedAt = now();
        $written = 0;

        $cooperatives = $this->systemUsage
            ->scopeQuery(Cooperative::query()->kdkmp()->withCount(['members', 'pengurus', 'pengawas']))
            ->get();

        $monitorings = CooperativeMonitoring::query()
            ->where('reporting_period_id', $period->id)
            ->get()
            ->keyBy('cooperative_id');

        $conditionMap = $this->conditions->classifyScopeLive(null, $period);

        DB::transaction(function () use ($cooperatives, $monitorings, $period, $capturedAt, $conditionMap, &$written): void {
            foreach ($cooperatives as $cooperative) {
                /** @var CooperativeMonitoring|null $monitoring */
                $monitoring = $monitorings->get($cooperative->id);
                $payload = $this->buildPayload(
                    $cooperative,
                    $period,
                    $monitoring,
                    $capturedAt,
                    $conditionMap[$cooperative->id] ?? null,
                );

                CooperativePeriodSnapshot::query()->updateOrCreate(
                    [
                        'cooperative_id' => $cooperative->id,
                        'reporting_period_id' => $period->id,
                    ],
                    $payload,
                );

                $written++;
            }
        });

        return $written;
    }

    /**
     * Agregat snapshot untuk dashboard (scope kecamatan opsional).
     *
     * @return array{
     *     total: int, active: int, inactive: int,
     *     members: int, pengurus: int, pengawas: int,
     *     officials_with_account: int, business_volume: float,
     *     assets: float, capital: float,
     *     usage_levels: array<string, int>,
     *     condition_counts: array<string, int>,
     * }|null null kalau belum ada snapshot
     */
    public function aggregate(ReportingPeriod $period, ?int $districtId = null): ?array
    {
        if (! $this->hasSnapshots($period)) {
            return null;
        }

        $query = CooperativePeriodSnapshot::query()
            ->where('reporting_period_id', $period->id)
            ->when(
                $districtId !== null,
                fn (Builder $builder) => $builder->whereHas(
                    'cooperative.village',
                    fn (Builder $villageQuery) => $villageQuery->where('district_id', $districtId),
                ),
            );

        $rows = $query->get();

        $usageLevels = array_fill_keys(
            array_map(fn (SystemUsageLevel $level): string => $level->value, SystemUsageLevel::cases()),
            0,
        );
        $conditionCounts = array_fill_keys(
            array_map(fn (ConditionClassification $level): string => $level->value, ConditionClassification::cases()),
            0,
        );

        if ($rows->isEmpty()) {
            return [
                'total' => 0,
                'active' => 0,
                'inactive' => 0,
                'members' => 0,
                'pengurus' => 0,
                'pengawas' => 0,
                'officials_with_account' => 0,
                'business_volume' => 0.0,
                'assets' => 0.0,
                'capital' => 0.0,
                'usage_levels' => $usageLevels,
                'condition_counts' => $conditionCounts,
            ];
        }

        foreach ($rows as $row) {
            $usageLevels[$row->system_usage_level->value]++;

            if ($row->condition_classification !== null) {
                $conditionCounts[$row->condition_classification->value]++;
            }
        }

        $active = $rows->where('cooperative_status', 'active')->count();

        return [
            'total' => $rows->count(),
            'active' => $active,
            'inactive' => $rows->count() - $active,
            'members' => (int) $rows->sum('members_count'),
            'pengurus' => (int) $rows->sum('pengurus_count'),
            'pengawas' => (int) $rows->sum('pengawas_count'),
            'officials_with_account' => (int) $rows->sum('linked_officials_count'),
            'business_volume' => (float) $rows
                ->filter(fn (CooperativePeriodSnapshot $row): bool => $row->business_volume_source !== MetricSource::Unavailable)
                ->sum(fn (CooperativePeriodSnapshot $row): float => (float) ($row->business_volume ?? 0)),
            'assets' => (float) $rows
                ->filter(fn (CooperativePeriodSnapshot $row): bool => $row->assets_source !== MetricSource::Unavailable)
                ->sum(fn (CooperativePeriodSnapshot $row): float => (float) ($row->assets ?? 0)),
            'capital' => (float) $rows
                ->filter(fn (CooperativePeriodSnapshot $row): bool => $row->capital_source !== MetricSource::Unavailable)
                ->sum(fn (CooperativePeriodSnapshot $row): float => (float) ($row->capital ?? 0)),
            'usage_levels' => $usageLevels,
            'condition_counts' => $conditionCounts,
        ];
    }

    /**
     * Tren agregat periode terpilih vs triwulan sebelumnya (hanya dari snapshot).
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
    public function trendAgainstPrevious(ReportingPeriod $period, ?int $districtId = null): array
    {
        $empty = [
            'available' => false,
            'reason' => null,
            'current_period' => ['id' => $period->id, 'label' => $period->label()],
            'previous_period' => null,
            'metrics' => [],
        ];

        if (! $this->hasSnapshots($period)) {
            return [...$empty, 'reason' => 'current_missing'];
        }

        $previous = $period->previous();

        if ($previous === null) {
            return [...$empty, 'reason' => 'no_previous'];
        }

        $empty['previous_period'] = ['id' => $previous->id, 'label' => $previous->label()];

        if (! $this->hasSnapshots($previous)) {
            return [...$empty, 'reason' => 'previous_missing'];
        }

        $current = $this->aggregate($period, $districtId);
        $prior = $this->aggregate($previous, $districtId);

        if ($current === null || $prior === null) {
            return [...$empty, 'reason' => 'aggregate_empty'];
        }

        $definitions = [
            ['key' => 'members', 'label' => 'Anggota', 'integer' => true],
            ['key' => 'business_volume', 'label' => 'Volume usaha', 'integer' => false],
            ['key' => 'assets', 'label' => 'Aset', 'integer' => false],
            ['key' => 'capital', 'label' => 'Modal sendiri', 'integer' => false],
        ];

        $metrics = [];

        foreach ($definitions as $definition) {
            $currentValue = $current[$definition['key']] ?? 0;
            $previousValue = $prior[$definition['key']] ?? 0;
            $delta = $currentValue - $previousValue;
            $deltaPercent = $previousValue != 0
                ? (($delta / $previousValue) * 100)
                : null;

            $direction = match (true) {
                abs((float) $delta) < 0.00001 => 'flat',
                $delta > 0 => 'up',
                default => 'down',
            };

            $metrics[] = [
                'key' => $definition['key'],
                'label' => $definition['label'],
                'current' => $definition['integer'] ? (int) $currentValue : (float) $currentValue,
                'previous' => $definition['integer'] ? (int) $previousValue : (float) $previousValue,
                'delta' => $definition['integer'] ? (int) $delta : (float) $delta,
                'delta_percent' => $deltaPercent === null ? null : round((float) $deltaPercent, 1),
                'direction' => $direction,
            ];
        }

        return [
            'available' => true,
            'reason' => null,
            'current_period' => ['id' => $period->id, 'label' => $period->label()],
            'previous_period' => ['id' => $previous->id, 'label' => $previous->label()],
            'metrics' => $metrics,
        ];
    }

    /**
     * Deret agregat snapshot beberapa triwulan (untuk ChartWidget line).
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

        $periods = ReportingPeriod::query()
            ->orderByDesc('year')
            ->orderByDesc('quarter')
            ->limit($limit)
            ->get()
            ->sortBy([
                ['year', 'asc'],
                ['quarter', 'asc'],
            ])
            ->values();

        $labels = [];
        $members = [];
        $businessVolume = [];
        $assets = [];
        $capital = [];

        foreach ($periods as $period) {
            $aggregate = $this->aggregate($period, $districtId);

            if ($aggregate === null) {
                continue;
            }

            $labels[] = $period->label();
            $members[] = (int) $aggregate['members'];
            $businessVolume[] = (float) $aggregate['business_volume'];
            $assets[] = (float) $aggregate['assets'];
            $capital[] = (float) $aggregate['capital'];
        }

        return [
            'labels' => $labels,
            'series' => [
                'members' => $members,
                'business_volume' => $businessVolume,
                'assets' => $assets,
                'capital' => $capital,
            ],
            'period_count' => count($labels),
        ];
    }

    /**
     * @param  array{classification: ConditionClassification, reasons: list<string>}|null  $condition
     * @return array<string, mixed>
     */
    private function buildPayload(
        Cooperative $cooperative,
        ReportingPeriod $period,
        ?CooperativeMonitoring $monitoring,
        mixed $capturedAt,
        ?array $condition,
    ): array {
        [$businessVolume, $businessSource] = $this->resolveBusinessVolume($cooperative, $period, $monitoring);
        [$assets, $assetsSource] = $this->resolveNullableMetric($monitoring?->assets_override);
        [$capital, $capitalSource] = $this->resolveNullableMetric($monitoring?->capital_override);

        return [
            'cooperative_status' => (string) $cooperative->status,
            'members_count' => (int) $cooperative->members_count,
            'pengurus_count' => (int) $cooperative->pengurus_count,
            'pengawas_count' => (int) $cooperative->pengawas_count,
            'linked_officials_count' => (int) ($cooperative->getAttribute('linked_officials_count') ?? 0),
            'business_volume' => $businessVolume,
            'business_volume_source' => $businessSource->value,
            'assets' => $assets,
            'assets_source' => $assetsSource->value,
            'capital' => $capital,
            'capital_source' => $capitalSource->value,
            'system_usage_level' => $this->systemUsage->levelFromRecord($cooperative)->value,
            'condition_classification' => $condition['classification']->value ?? null,
            'condition_dimensions' => $condition === null ? null : [
                'reasons' => $condition['reasons'],
            ],
            'captured_at' => $capturedAt,
        ];
    }

    /**
     * @return array{0: ?float, 1: MetricSource}
     */
    private function resolveBusinessVolume(
        Cooperative $cooperative,
        ReportingPeriod $period,
        ?CooperativeMonitoring $monitoring,
    ): array {
        if ($monitoring !== null && $monitoring->business_volume_override !== null) {
            return [(float) $monitoring->business_volume_override, MetricSource::Manual];
        }

        $systemVolume = $this->systemBusinessVolume(collect([$cooperative->id]), $period);

        return [$systemVolume, MetricSource::System];
    }

    /**
     * @return array{0: ?float, 1: MetricSource}
     */
    private function resolveNullableMetric(mixed $override): array
    {
        if ($override === null) {
            return [null, MetricSource::Unavailable];
        }

        return [(float) $override, MetricSource::Manual];
    }

    /**
     * @param  Collection<int, int>  $cooperativeIds
     */
    private function systemBusinessVolume(Collection $cooperativeIds, ReportingPeriod $period): float
    {
        if ($cooperativeIds->isEmpty()) {
            return 0.0;
        }

        $posRevenue = (float) PosTransaction::query()
            ->whereIn('cooperative_id', $cooperativeIds)
            ->where('status', 'completed')
            ->whereDate('transaction_date', '>=', $period->start_date)
            ->whereDate('transaction_date', '<=', $period->end_date)
            ->sum('total_amount');

        $marketplaceRevenue = (float) Order::query()
            ->whereIn('cooperative_id', $cooperativeIds)
            ->where('status', 'completed')
            ->whereDate('order_date', '>=', $period->start_date)
            ->whereDate('order_date', '<=', $period->end_date)
            ->sum('total_amount');

        return $posRevenue + $marketplaceRevenue;
    }
}
