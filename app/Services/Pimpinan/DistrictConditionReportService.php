<?php

namespace App\Services\Pimpinan;

use App\Enums\ConditionClassification;
use App\Exports\Pimpinan\DistrictConditionExport;
use App\Models\Cooperative;
use App\Models\CooperativePeriodSnapshot;
use App\Models\ReportingPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Laporan sebaran kondisi 4 warna per kecamatan (ekspor Excel portal pimpinan).
 */
class DistrictConditionReportService
{
    public function __construct(
        private readonly ConditionClassificationService $conditions,
        private readonly PeriodSnapshotService $snapshots,
        private readonly KdkmpOverviewService $overview,
    ) {}

    /**
     * @return Collection<int, array{
     *     district_id: int|null,
     *     district: string,
     *     total: int,
     *     prioritas: int,
     *     perlu_pembinaan: int,
     *     cukup: int,
     *     baik: int,
     *     data_mode: string
     * }>
     */
    public function rows(?ReportingPeriod $period = null, ?int $districtId = null): Collection
    {
        $districtMeta = $this->overview->perDistrict()
            ->keyBy('district_id');

        if ($districtId !== null) {
            $districtMeta = $districtMeta->only([$districtId]);
        }

        $countsByDistrict = $this->classificationCountsByDistrict($period, $districtId);
        $dataMode = $this->resolveDataMode($period);

        $rows = $districtMeta->map(function (array $district) use ($countsByDistrict, $dataMode): array {
            $counts = $countsByDistrict[(int) $district['district_id']] ?? $this->emptyCounts();

            return [
                'district_id' => (int) $district['district_id'],
                'district' => (string) $district['district'],
                'total' => array_sum($counts),
                'prioritas' => $counts[ConditionClassification::Prioritas->value],
                'perlu_pembinaan' => $counts[ConditionClassification::PerluPembinaan->value],
                'cukup' => $counts[ConditionClassification::Cukup->value],
                'baik' => $counts[ConditionClassification::Baik->value],
                'data_mode' => $dataMode,
            ];
        })->values();

        $unmapped = $countsByDistrict[0] ?? null;

        if ($unmapped !== null && array_sum($unmapped) > 0 && $districtId === null) {
            $rows->push([
                'district_id' => null,
                'district' => 'Tidak dipetakan',
                'total' => array_sum($unmapped),
                'prioritas' => $unmapped[ConditionClassification::Prioritas->value],
                'perlu_pembinaan' => $unmapped[ConditionClassification::PerluPembinaan->value],
                'cukup' => $unmapped[ConditionClassification::Cukup->value],
                'baik' => $unmapped[ConditionClassification::Baik->value],
                'data_mode' => $dataMode,
            ]);
        }

        return $rows->sortBy('district')->values();
    }

    public function downloadExcel(?ReportingPeriod $period = null, ?int $districtId = null): BinaryFileResponse
    {
        $rows = $this->rows($period, $districtId);
        $periodLabel = $period?->label() ?? 'semua-periode';
        $safeLabel = str($periodLabel)->slug('_')->toString();
        $filename = 'laporan_kondisi_kecamatan_'.$safeLabel.'_'.now()->format('Ymd_His').'.xlsx';

        return Excel::download(
            new DistrictConditionExport($rows, $period?->label()),
            $filename,
        );
    }

    /**
     * @return array<int, array<string, int>>
     */
    private function classificationCountsByDistrict(?ReportingPeriod $period, ?int $districtId): array
    {
        if (
            $period !== null
            && $period->isLocked()
            && $this->snapshots->hasSnapshots($period)
        ) {
            return $this->fromSnapshots($period, $districtId);
        }

        return $this->fromLive($period, $districtId);
    }

    /**
     * @return array<int, array<string, int>>
     */
    private function fromSnapshots(ReportingPeriod $period, ?int $districtId): array
    {
        $rows = CooperativePeriodSnapshot::query()
            ->with(['cooperative.village:id,district_id'])
            ->where('reporting_period_id', $period->id)
            ->whereNotNull('condition_classification')
            ->when(
                $districtId !== null,
                fn (Builder $builder) => $builder->whereHas(
                    'cooperative.village',
                    fn (Builder $villageQuery) => $villageQuery->where('district_id', $districtId),
                ),
            )
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $key = (int) ($row->cooperative?->village?->district_id ?? 0);
            $result[$key] ??= $this->emptyCounts();
            $classification = $row->condition_classification?->value;

            if ($classification !== null && isset($result[$key][$classification])) {
                $result[$key][$classification]++;
            }
        }

        return $result;
    }

    /**
     * @return array<int, array<string, int>>
     */
    private function fromLive(?ReportingPeriod $period, ?int $districtId): array
    {
        $map = $this->conditions->classifyScope($districtId, $period);

        if ($map === []) {
            return [];
        }

        $cooperatives = Cooperative::query()
            ->kdkmp()
            ->with('village:id,district_id')
            ->whereIn('id', array_keys($map))
            ->get()
            ->keyBy('id');

        $result = [];

        foreach ($map as $cooperativeId => $row) {
            $cooperative = $cooperatives->get($cooperativeId);
            $key = (int) ($cooperative?->village?->district_id ?? 0);
            $result[$key] ??= $this->emptyCounts();
            $result[$key][$row['classification']->value]++;
        }

        return $result;
    }

    /**
     * @return array<string, int>
     */
    private function emptyCounts(): array
    {
        return array_fill_keys(
            array_map(fn (ConditionClassification $c): string => $c->value, ConditionClassification::cases()),
            0,
        );
    }

    private function resolveDataMode(?ReportingPeriod $period): string
    {
        if (
            $period !== null
            && $period->isLocked()
            && $this->snapshots->hasSnapshots($period)
        ) {
            return 'snapshot';
        }

        return 'live';
    }
}
