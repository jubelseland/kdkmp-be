<?php

namespace App\Services\Pimpinan;

use App\Enums\MonitoringStatus;
use App\Enums\SystemUsageLevel;
use App\Models\Cooperative;
use App\Models\CooperativeDocument;
use App\Models\CooperativeDocumentType;
use App\Models\CooperativeMonitoring;
use App\Models\Order;
use App\Models\PosTransaction;
use App\Models\ReportingPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Agregasi profil & kondisi 274 KDKMP untuk portal pimpinan.
 * Satu sumber angka, dipakai widget dashboard dan laporan agar tidak ada mesin hitung ganda.
 */
class KdkmpOverviewService
{
    /**
     * Target resmi jumlah KDKMP sesuai kontrak kerja portal pimpinan.
     * Bukan count(cooperatives) — daftar 274 adalah target, bukan hasil registrasi.
     */
    public const TARGET_TOTAL = 274;

    public function __construct(
        private readonly SystemUsageService $systemUsage,
        private readonly PeriodSnapshotService $snapshots,
        private readonly ConditionClassificationService $conditions,
    ) {}

    /**
     * @return array{
     *     target: int, total: int, active: int, inactive: int,
     *     members: int, pengurus: int, pengawas: int,
     *     officials_with_account: int, business_volume: float,
     *     usage_levels: array<string, int>,
     *     documents_uploaded: int, documents_required: int, documents_completeness: float,
     *     period: ?array{id: int, label: string, start_date: string, end_date: string, data_mode: string},
     *     monitoring_done: int, monitoring_not_reported: int,
     *     condition_counts: array<string, int>,
     *     open_follow_ups: int,
     * }
     */
    public function summary(?int $districtId = null, ?ReportingPeriod $period = null): array
    {
        $snapshotAggregate = $period !== null && $period->isLocked()
            ? $this->snapshots->aggregate($period, $districtId)
            : null;

        $conditionSummary = $this->conditions->summary($districtId, $period);

        if ($snapshotAggregate !== null) {
            $total = $snapshotAggregate['total'];
            $cooperativeIds = $this->baseQuery($districtId)->pluck('id');
            [$documentsUploaded, $documentsRequired] = $this->documentCompleteness($cooperativeIds, $total);
            [$monitoringDone, $monitoringNotReported] = $this->monitoringCoverage($cooperativeIds, $period);

            return [
                'target' => self::TARGET_TOTAL,
                'total' => $snapshotAggregate['total'],
                'active' => $snapshotAggregate['active'],
                'inactive' => $snapshotAggregate['inactive'],
                'members' => $snapshotAggregate['members'],
                'pengurus' => $snapshotAggregate['pengurus'],
                'pengawas' => $snapshotAggregate['pengawas'],
                'officials_with_account' => $snapshotAggregate['officials_with_account'],
                'business_volume' => $snapshotAggregate['business_volume'],
                'usage_levels' => $snapshotAggregate['usage_levels'],
                'documents_uploaded' => $documentsUploaded,
                'documents_required' => $documentsRequired,
                'documents_completeness' => $documentsRequired > 0 ? ($documentsUploaded / $documentsRequired) * 100 : 0.0,
                'period' => [
                    'id' => $period->id,
                    'label' => $period->label(),
                    'start_date' => $period->start_date->toDateString(),
                    'end_date' => $period->end_date->toDateString(),
                    'data_mode' => 'snapshot',
                ],
                'monitoring_done' => $monitoringDone,
                'monitoring_not_reported' => $monitoringNotReported,
                'condition_counts' => $snapshotAggregate['condition_counts'] ?? $conditionSummary['counts'],
                'open_follow_ups' => $conditionSummary['open_follow_ups'],
            ];
        }

        $total = $this->baseQuery($districtId)->count();
        $active = $this->baseQuery($districtId)->where('status', 'active')->count();

        $counts = $this->systemUsage
            ->scopeQuery($this->baseQuery($districtId)->withCount(['members', 'pengurus', 'pengawas']))
            ->get();

        $usageLevels = array_fill_keys(
            array_map(fn (SystemUsageLevel $level): string => $level->value, SystemUsageLevel::cases()),
            0,
        );

        foreach ($counts as $row) {
            $usageLevels[$this->systemUsage->levelFromRecord($row)->value]++;
        }

        $cooperativeIds = $counts->pluck('id');
        [$documentsUploaded, $documentsRequired] = $this->documentCompleteness($cooperativeIds, $total);
        [$monitoringDone, $monitoringNotReported] = $this->monitoringCoverage($cooperativeIds, $period);

        return [
            'target' => self::TARGET_TOTAL,
            'total' => $total,
            'active' => $active,
            'inactive' => $total - $active,
            'members' => (int) $counts->sum('members_count'),
            'pengurus' => (int) $counts->sum('pengurus_count'),
            'pengawas' => (int) $counts->sum('pengawas_count'),
            'officials_with_account' => (int) $counts->sum('linked_officials_count'),
            'business_volume' => $this->businessVolume($cooperativeIds, $period),
            'usage_levels' => $usageLevels,
            'documents_uploaded' => $documentsUploaded,
            'documents_required' => $documentsRequired,
            'documents_completeness' => $documentsRequired > 0 ? ($documentsUploaded / $documentsRequired) * 100 : 0.0,
            'period' => $period === null ? null : [
                'id' => $period->id,
                'label' => $period->label(),
                'start_date' => $period->start_date->toDateString(),
                'end_date' => $period->end_date->toDateString(),
                'data_mode' => 'live',
            ],
            'monitoring_done' => $monitoringDone,
            'monitoring_not_reported' => $monitoringNotReported,
            'condition_counts' => $conditionSummary['counts'],
            'open_follow_ups' => $conditionSummary['open_follow_ups'],
        ];
    }

    /**
     * "274 KDKMP | N Dokumen | X% Lengkap" (item 2.3). N = dokumen wajib yang sudah diunggah,
     * dibandingkan total slot wajib (jumlah jenis wajib × jumlah KDKMP di scope ini).
     *
     * @param  Collection<int, int>  $cooperativeIds
     * @return array{0: int, 1: int} [terunggah, wajib]
     */
    private function documentCompleteness(Collection $cooperativeIds, int $totalCooperatives): array
    {
        $requiredTypeCount = CooperativeDocumentType::query()->where('is_required', true)->count();

        $uploaded = $cooperativeIds->isEmpty() ? 0 : CooperativeDocument::query()
            ->whereIn('cooperative_id', $cooperativeIds)
            ->whereHas('documentType', fn (Builder $query) => $query->where('is_required', true))
            ->count();

        return [$uploaded, $requiredTypeCount * $totalCooperatives];
    }

    /**
     * Omset POS + marketplace yang sudah selesai (completed), lintas KDKMP di scope ini.
     * Bila periode dipilih (dan belum snapshot), dibatasi rentang start_date–end_date.
     *
     * @param  Collection<int, int>  $cooperativeIds
     */
    private function businessVolume(Collection $cooperativeIds, ?ReportingPeriod $period = null): float
    {
        if ($cooperativeIds->isEmpty()) {
            return 0.0;
        }

        $posRevenue = (float) PosTransaction::query()
            ->whereIn('cooperative_id', $cooperativeIds)
            ->where('status', 'completed')
            ->when(
                $period !== null,
                fn (Builder $query) => $query
                    ->whereDate('transaction_date', '>=', $period->start_date)
                    ->whereDate('transaction_date', '<=', $period->end_date),
            )
            ->sum('total_amount');

        $marketplaceRevenue = (float) Order::query()
            ->whereIn('cooperative_id', $cooperativeIds)
            ->where('status', 'completed')
            ->when(
                $period !== null,
                fn (Builder $query) => $query
                    ->whereDate('order_date', '>=', $period->start_date)
                    ->whereDate('order_date', '<=', $period->end_date),
            )
            ->sum('total_amount');

        return $posRevenue + $marketplaceRevenue;
    }

    /**
     * Coverage monitoring dinas untuk periode terpilih.
     * "Sudah" = ada catatan status sudah; sisanya dihitung belum dimonitor.
     *
     * @param  Collection<int, int>  $cooperativeIds
     * @return array{0: int, 1: int} [sudah, belum dimonitor]
     */
    private function monitoringCoverage(Collection $cooperativeIds, ?ReportingPeriod $period): array
    {
        if ($period === null || $cooperativeIds->isEmpty()) {
            return [0, 0];
        }

        $done = CooperativeMonitoring::query()
            ->where('reporting_period_id', $period->id)
            ->where('status', MonitoringStatus::Sudah->value)
            ->whereIn('cooperative_id', $cooperativeIds)
            ->distinct()
            ->count('cooperative_id');

        return [$done, max(0, $cooperativeIds->count() - $done)];
    }

    /**
     * Sebaran KDKMP per kecamatan, untuk filter dan drill-down laporan.
     *
     * @return Collection<int, array{district_id: int, district: string, total: int, active: int}>
     */
    public function perDistrict(): Collection
    {
        return Cooperative::query()
            ->kdkmp()
            ->join('villages', 'villages.id', '=', 'cooperatives.village_id')
            ->join('districts', 'districts.id', '=', 'villages.district_id')
            ->selectRaw(
                'districts.id as district_id, districts.name as district_name, '.
                'count(*) as total, sum(case when cooperatives.status = ? then 1 else 0 end) as active',
                ['active']
            )
            ->groupBy('districts.id', 'districts.name')
            ->orderBy('districts.name')
            ->get()
            ->map(fn (object $row): array => [
                'district_id' => (int) $row->district_id,
                'district' => (string) $row->district_name,
                'total' => (int) $row->total,
                'active' => (int) $row->active,
            ]);
    }

    private function baseQuery(?int $districtId): Builder
    {
        $query = Cooperative::query()->kdkmp();

        if ($districtId !== null) {
            $query->whereHas('village', fn (Builder $q) => $q->where('district_id', $districtId));
        }

        return $query;
    }
}
