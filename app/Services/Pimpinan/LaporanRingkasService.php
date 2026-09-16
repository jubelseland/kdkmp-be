<?php

namespace App\Services\Pimpinan;

use App\Enums\ConditionClassification;
use App\Exports\Pimpinan\LaporanRingkasExport;
use App\Models\Cooperative;
use App\Models\ReportingPeriod;
use App\Support\Pimpinan\PimpinanRequestMemo;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Laporan ringkas portal pimpinan (poin 10 requirement):
 * filter periode + kecamatan → ringkasan kondisi, monitoring, TL, KKPKK MVP, tren, prioritas.
 *
 * Menggunakan service agregasi yang sama dengan dashboard (satu mesin hitung).
 */
class LaporanRingkasService
{
    public function __construct(
        private readonly KdkmpOverviewService $overview,
        private readonly MonitoringOverviewService $monitoring,
        private readonly PembinaanOverviewService $pembinaan,
        private readonly KkpkkOverviewService $kkpkk,
        private readonly ConditionClassificationService $conditions,
        private readonly DistrictConditionReportService $districtConditions,
    ) {}

    /**
     * @return array{
     *     filters: array{period_label: string, district_label: string, data_mode: string},
     *     profil: array<string, mixed>,
     *     monitoring: array<string, mixed>,
     *     trends: array<string, mixed>,
     *     conditions: array{counts: array<string, int>, open_follow_ups: int},
     *     pembinaan: array<string, mixed>,
     *     kkpkk_mvp: array<string, mixed>,
     *     districts: list<array<string, mixed>>,
     *     priorities: list<array{id: int, name: string, district: string, classification: string, reasons: list<string>}>,
     * }
     */
    public function build(?ReportingPeriod $period = null, ?int $districtId = null): array
    {
        $key = 'laporan-ringkas:'.($period?->id ?? 'live').':'.($districtId ?? 'all');

        return PimpinanRequestMemo::remember($key, fn (): array => $this->buildReport($period, $districtId));
    }

    /**
     * @return array{
     *     filters: array{period_label: string, district_label: string, data_mode: string},
     *     profil: array<string, mixed>,
     *     monitoring: array<string, mixed>,
     *     trends: array<string, mixed>,
     *     conditions: array{counts: array<string, int>, open_follow_ups: int},
     *     pembinaan: array<string, mixed>,
     *     kkpkk_mvp: array<string, mixed>,
     *     districts: list<array<string, mixed>>,
     *     priorities: list<array{id: int, name: string, district: string, classification: string, reasons: list<string>}>,
     * }
     */
    private function buildReport(?ReportingPeriod $period = null, ?int $districtId = null): array
    {
        $profil = $this->overview->summary($districtId, $period);
        $monitoring = $this->monitoring->summary($period, $districtId);
        $trends = $this->monitoring->trends($period, $districtId);
        $conditions = $this->conditions->summary($districtId, $period);
        $pembinaan = $this->pembinaan->summary($period, $districtId);
        $kkpkk = $this->kkpkk->mvpSummary($period, $districtId);
        $districts = $this->districtConditions->rows($period, $districtId)->all();

        return [
            'filters' => [
                'period_label' => $period?->label() ?? 'Semua periode (live)',
                'district_label' => $this->districtLabel($districtId),
                'data_mode' => $profil['period']['data_mode'] ?? 'live',
            ],
            'profil' => $profil,
            'monitoring' => $monitoring,
            'trends' => $trends,
            'conditions' => $conditions,
            'pembinaan' => $pembinaan,
            'kkpkk_mvp' => $kkpkk,
            'districts' => $districts,
            'priorities' => $this->priorityRows($period, $districtId),
        ];
    }

    public function downloadExcel(?ReportingPeriod $period = null, ?int $districtId = null): BinaryFileResponse
    {
        $report = $this->build($period, $districtId);
        $periodLabel = $period?->label() ?? 'semua-periode';
        $safeLabel = str($periodLabel)->slug('_')->toString();
        $districtSlug = str($report['filters']['district_label'])->slug('_')->toString();
        $filename = 'laporan_ringkas_'.$safeLabel.'_'.$districtSlug.'_'.now()->format('Ymd_His').'.xlsx';

        return Excel::download(new LaporanRingkasExport($report), $filename);
    }

    /**
     * @return list<array{id: int, name: string, district: string, classification: string, reasons: list<string>}>
     */
    private function priorityRows(?ReportingPeriod $period, ?int $districtId): array
    {
        $map = $this->conditions->classifyScope($districtId, $period);
        $priorityIds = collect($map)
            ->filter(fn (array $row): bool => in_array(
                $row['classification'],
                [ConditionClassification::Prioritas, ConditionClassification::PerluPembinaan],
                true,
            ))
            ->keys()
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        if ($priorityIds === []) {
            return [];
        }

        $cooperatives = Cooperative::query()
            ->kdkmp()
            ->with('village.district:id,name')
            ->whereIn('id', $priorityIds)
            ->orderBy('name')
            ->get(['id', 'name', 'village_id']);

        return $cooperatives->map(function (Cooperative $cooperative) use ($map): array {
            $row = $map[$cooperative->id] ?? null;

            return [
                'id' => $cooperative->id,
                'name' => $cooperative->name,
                'district' => $cooperative->village?->district?->name ?? 'Tidak dipetakan',
                'classification' => $row['classification']->label() ?? ConditionClassification::Prioritas->label(),
                'reasons' => array_values($row['reasons'] ?? []),
            ];
        })->all();
    }

    private function districtLabel(?int $districtId): string
    {
        if ($districtId === null) {
            return 'Semua kecamatan';
        }

        $name = $this->overview->perDistrict()
            ->firstWhere('district_id', $districtId)['district'] ?? null;

        return $name ? (string) $name : 'Kecamatan #'.$districtId;
    }
}
