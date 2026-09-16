<?php

namespace App\Services\Pimpinan;

use App\Enums\HealthCategory;
use App\Enums\MonitoringAspect;
use App\Enums\PerformanceIndicator;
use App\Models\CooperativePerformanceAssessment;
use App\Models\ReportingPeriod;
use App\Support\Pimpinan\PimpinanRequestMemo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Menu KKPKK pimpinan: referensi full + agregat skor MVP 6 indikator.
 */
class KkpkkOverviewService
{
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
     * @return array{
     *     period: ?array{id: int, label: string},
     *     assessed_cooperatives: int,
     *     average_mvp_score: ?float,
     *     category_counts: array<string, array{label: string, count: int}>,
     * }
     */
    public function mvpSummary(?ReportingPeriod $period = null, ?int $districtId = null): array
    {
        $key = 'kkpkk-mvp-summary:'.($period?->id ?? 'all').':'.($districtId ?? 'all');

        return PimpinanRequestMemo::remember($key, function () use ($period, $districtId): array {
            $query = CooperativePerformanceAssessment::query()
                ->with('scores')
                ->when(
                    $period !== null,
                    fn (Builder $builder) => $builder->where('reporting_period_id', $period->id),
                )
                ->when(
                    $districtId !== null,
                    fn (Builder $builder) => $builder->whereHas(
                        'cooperative.village',
                        fn (Builder $villageQuery) => $villageQuery->where('district_id', $districtId),
                    ),
                );

            $assessments = $query->get();

            $categoryCounts = collect(HealthCategory::cases())
                ->mapWithKeys(fn (HealthCategory $category): array => [
                    $category->value => ['label' => $category->label(), 'count' => 0],
                ])
                ->all();

            foreach ($assessments as $assessment) {
                foreach ($assessment->scores as $score) {
                    $categoryKey = $score->category->value;
                    if (isset($categoryCounts[$categoryKey])) {
                        $categoryCounts[$categoryKey]['count']++;
                    }
                }
            }

            $avg = $assessments->avg(fn (CooperativePerformanceAssessment $row): float => (float) ($row->mvp_score_percent ?? 0));

            return [
                'period' => $period === null ? null : [
                    'id' => $period->id,
                    'label' => $period->label(),
                ],
                'assessed_cooperatives' => $assessments->count(),
                'average_mvp_score' => $assessments->isEmpty() ? null : round((float) $avg, 1),
                'category_counts' => $categoryCounts,
            ];
        });
    }
}
