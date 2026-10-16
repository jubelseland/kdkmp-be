<?php

namespace App\Services\Pimpinan;

use App\Enums\HealthCategory;
use App\Enums\MonitoringAspect;
use App\Enums\PerformanceIndicator;
use App\Models\CooperativePerformanceAssessment;
use App\Models\CooperativePerformanceScore;
use App\Models\ReportingPeriod;
use App\Support\Pimpinan\PimpinanRequestMemo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Menu KKPKK pimpinan: referensi full + hasil 6 indikator per KDKMP.
 *
 * Satu KDKMP = satu kategori dari skor gabungan (bukan per baris skor indikator),
 * supaya total sebaran sama dengan jumlah KDKMP yang dinilai.
 */
class KkpkkOverviewService
{
    public function __construct(
        private readonly PerformanceIndicatorScoringService $scoring,
    ) {}

    /**
     * @return array{
     *     available: bool,
     *     reason: string,
     *     aspects: list<array{key: string, label: string, weight_percent: int, components: int}>,
     *     predicates: list<array{min: ?int, max: ?int, label: string}>,
     *     mvp_indicators: list<array{key: string, label: string}>,
     * }
     */
    public function reference(): array
    {
        return [
            'available' => true,
            'reason' => 'mvp_six_indicators',
            'aspects' => [
                [
                    'key' => MonitoringAspect::TataKelola->value,
                    'label' => MonitoringAspect::TataKelola->label(),
                    'weight_percent' => 30,
                    'components' => 17,
                ],
                [
                    'key' => MonitoringAspect::ProfilRisiko->value,
                    'label' => MonitoringAspect::ProfilRisiko->label(),
                    'weight_percent' => 15,
                    'components' => 12,
                ],
                [
                    'key' => MonitoringAspect::KinerjaKeuangan->value,
                    'label' => MonitoringAspect::KinerjaKeuangan->label(),
                    'weight_percent' => 40,
                    'components' => 23,
                ],
                [
                    'key' => MonitoringAspect::Permodalan->value,
                    'label' => MonitoringAspect::Permodalan->label(),
                    'weight_percent' => 15,
                    'components' => 3,
                ],
            ],
            'predicates' => [
                ['min' => null, 'max' => 50, 'label' => 'Dalam Pengawasan Khusus'],
                ['min' => 51, 'max' => 65, 'label' => 'Dalam Pengawasan'],
                ['min' => 66, 'max' => 79, 'label' => 'Cukup Sehat'],
                ['min' => 80, 'max' => null, 'label' => 'Sehat'],
            ],
            'mvp_indicators' => collect(PerformanceIndicator::cases())
                ->map(fn (PerformanceIndicator $indicator): array => [
                    'key' => $indicator->value,
                    'label' => $indicator->label(),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Ringkasan per KDKMP: satu koperasi = satu kategori dari skor gabungan.
     *
     * @return array{
     *     period: ?array{id: int, label: string},
     *     assessed_cooperatives: int,
     *     average_mvp_score: ?float,
     *     category_counts: array<string, array{label: string, count: int}>,
     * }
     */
    public function mvpSummary(
        ?ReportingPeriod $period = null,
        ?int $districtId = null,
        ?int $cooperativeId = null,
        ?PerformanceIndicator $indicator = null,
    ): array {
        $rows = $this->assessmentRows($period, $districtId, $cooperativeId, $indicator);

        $categoryCounts = collect(HealthCategory::cases())
            ->mapWithKeys(fn (HealthCategory $category): array => [
                $category->value => ['label' => $category->label(), 'count' => 0],
            ])
            ->all();

        foreach ($rows as $row) {
            $categoryCounts[$row['category']->value]['count']++;
        }

        return [
            'period' => $period === null ? null : [
                'id' => $period->id,
                'label' => $period->label(),
            ],
            'assessed_cooperatives' => $rows->count(),
            'average_mvp_score' => $rows->isEmpty() ? null : round((float) $rows->avg('score'), 1),
            'category_counts' => $categoryCounts,
        ];
    }

    /**
     * Jumlah KDKMP per kategori untuk tiap indikator (hanya indikator terpilih bila difilter).
     *
     * @return list<array{indicator: PerformanceIndicator, label: string, counts: array<string, int>, total: int}>
     */
    public function indicatorDistribution(
        ?ReportingPeriod $period = null,
        ?int $districtId = null,
        ?int $cooperativeId = null,
        ?PerformanceIndicator $indicator = null,
    ): array {
        $rows = $this->assessmentRows($period, $districtId, $cooperativeId, $indicator);

        return collect($this->indicatorsFor($indicator))
            ->map(function (PerformanceIndicator $indicator) use ($rows): array {
                $counts = array_fill_keys(
                    array_map(fn (HealthCategory $category): string => $category->value, HealthCategory::cases()),
                    0,
                );

                foreach ($rows as $row) {
                    $category = $row['indicator_categories'][$indicator->value] ?? null;

                    if ($category instanceof HealthCategory) {
                        $counts[$category->value]++;
                    }
                }

                return [
                    'indicator' => $indicator,
                    'label' => $indicator->label(),
                    'counts' => $counts,
                    'total' => array_sum($counts),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Hasil penilaian per KDKMP, keyed by assessment id.
     * Tanpa periode: penilaian terbaru tiap koperasi.
     * Dengan indikator: skor & kategori KDKMP mengikuti indikator itu saja (kategori kredit KKHP, bukan ambang skor gabungan).
     *
     * @return Collection<int, array{
     *     assessment_id: int,
     *     cooperative_id: int,
     *     cooperative_name: string,
     *     district: ?string,
     *     period_label: ?string,
     *     score: float,
     *     category: HealthCategory,
     *     indicator_categories: array<string, HealthCategory>,
     *     weak_indicators: list<string>,
     * }>
     */
    public function assessmentRows(
        ?ReportingPeriod $period = null,
        ?int $districtId = null,
        ?int $cooperativeId = null,
        ?PerformanceIndicator $indicator = null,
    ): Collection {
        $key = 'kkpkk-rows:'.($period?->id ?? 'latest').':'.($districtId ?? 'all').':'.($cooperativeId ?? 'all').':'.($indicator?->value ?? 'all');

        return PimpinanRequestMemo::remember(
            $key,
            fn (): Collection => $this->buildAssessmentRows($period, $districtId, $cooperativeId, $indicator),
        );
    }

    /**
     * Rincian penilaian 6 indikator satu KDKMP (untuk panel detail di antrian prioritas).
     * Tanpa periode: penilaian terbaru. Indikator terburuk diurutkan paling atas.
     *
     * @return array{
     *     assessment_id: int,
     *     period_label: ?string,
     *     assessed_at: ?string,
     *     assessed_by: ?string,
     *     score: float,
     *     category: HealthCategory,
     *     indicators: list<array{indicator: PerformanceIndicator, label: string, ratio_percent: ?float, credit: int, category: HealthCategory}>,
     * }|null
     */
    public function cooperativeAssessmentDetail(int $cooperativeId, ?ReportingPeriod $period = null): ?array
    {
        $assessment = CooperativePerformanceAssessment::query()
            ->with(['scores', 'reportingPeriod', 'assessedBy:id,name'])
            ->where('cooperative_id', $cooperativeId)
            ->when(
                $period !== null,
                fn (Builder $builder) => $builder->where('reporting_period_id', $period->id),
                fn (Builder $builder) => $builder->orderByDesc('assessed_at')->orderByDesc('id'),
            )
            ->first();

        if ($assessment === null || $assessment->scores->isEmpty()) {
            return null;
        }

        $score = $assessment->mvp_score_percent !== null
            ? (float) $assessment->mvp_score_percent
            : $this->scoring->averageScorePercent(
                $assessment->scores->map(fn (CooperativePerformanceScore $row): int => (int) $row->credit_score)->values()->all(),
            );

        return [
            'assessment_id' => $assessment->id,
            'period_label' => $assessment->reportingPeriod?->label(),
            'assessed_at' => $assessment->assessed_at?->translatedFormat('d M Y'),
            'assessed_by' => $assessment->assessedBy?->name,
            'score' => $score,
            'category' => HealthCategory::fromScorePercent($score),
            'indicators' => $assessment->scores
                ->sortBy([
                    fn (CooperativePerformanceScore $a, CooperativePerformanceScore $b): int => $b->credit_score <=> $a->credit_score,
                    fn (CooperativePerformanceScore $a, CooperativePerformanceScore $b): int => $a->indicator->sort() <=> $b->indicator->sort(),
                ])
                ->map(fn (CooperativePerformanceScore $row): array => [
                    'indicator' => $row->indicator,
                    'label' => $row->indicator->label(),
                    'ratio_percent' => $row->ratio_percent !== null ? (float) $row->ratio_percent : null,
                    'credit' => (int) $row->credit_score,
                    'category' => $row->category,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return list<PerformanceIndicator>
     */
    public function indicatorsFor(?PerformanceIndicator $indicator): array
    {
        return $indicator === null ? PerformanceIndicator::cases() : [$indicator];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function buildAssessmentRows(
        ?ReportingPeriod $period,
        ?int $districtId,
        ?int $cooperativeId,
        ?PerformanceIndicator $indicator,
    ): Collection {
        $assessments = CooperativePerformanceAssessment::query()
            ->with(['scores', 'reportingPeriod', 'cooperative.village.district'])
            ->whereHas('cooperative', fn (Builder $builder) => $builder->kdkmp())
            ->when(
                $period !== null,
                fn (Builder $builder) => $builder->where('reporting_period_id', $period->id),
                fn (Builder $builder) => $builder->orderByDesc('assessed_at')->orderByDesc('id'),
            )
            ->when(
                $districtId !== null,
                fn (Builder $builder) => $builder->whereHas(
                    'cooperative.village',
                    fn (Builder $villageQuery) => $villageQuery->where('district_id', $districtId),
                ),
            )
            ->when(
                $cooperativeId !== null,
                fn (Builder $builder) => $builder->where('cooperative_id', $cooperativeId),
            )
            ->get();

        if ($period === null) {
            $assessments = $assessments->unique('cooperative_id');
        }

        $indicatorValues = array_map(
            fn (PerformanceIndicator $indicator): string => $indicator->value,
            $this->indicatorsFor($indicator),
        );

        return $assessments->mapWithKeys(function (CooperativePerformanceAssessment $assessment) use ($indicator, $indicatorValues): array {
            $scores = $assessment->scores->filter(
                fn (CooperativePerformanceScore $score): bool => in_array($score->indicator?->value, $indicatorValues, true),
            );

            if ($scores->isEmpty()) {
                return [];
            }

            $scorePercent = $indicator === null && $assessment->mvp_score_percent !== null
                ? (float) $assessment->mvp_score_percent
                : $this->scoring->averageScorePercent(
                    $scores->map(fn (CooperativePerformanceScore $score): int => (int) $score->credit_score)->values()->all(),
                );

            $category = $indicator === null
                ? HealthCategory::fromScorePercent($scorePercent)
                : $scores->first()->category;

            return [$assessment->id => [
                'assessment_id' => $assessment->id,
                'cooperative_id' => $assessment->cooperative_id,
                'cooperative_name' => (string) $assessment->cooperative?->name,
                'district' => $assessment->cooperative?->village?->district?->name,
                'period_label' => $assessment->reportingPeriod?->label(),
                'score' => $scorePercent,
                'category' => $category,
                'indicator_categories' => $scores
                    ->mapWithKeys(fn (CooperativePerformanceScore $score): array => [$score->indicator->value => $score->category])
                    ->all(),
                'weak_indicators' => $scores
                    ->filter(fn (CooperativePerformanceScore $score): bool => $score->category === HealthCategory::TidakSehat)
                    ->map(fn (CooperativePerformanceScore $score): string => $score->indicator->shortLabel())
                    ->values()
                    ->all(),
            ]];
        });
    }
}
