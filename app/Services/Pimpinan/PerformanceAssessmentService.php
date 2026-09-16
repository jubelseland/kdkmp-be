<?php

namespace App\Services\Pimpinan;

use App\Enums\PerformanceIndicator;
use App\Models\Cooperative;
use App\Models\CooperativePerformanceAssessment;
use App\Models\ReportingPeriod;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Simpan penilaian 6 indikator MVP per koperasi per periode.
 *
 * @phpstan-type IndicatorInput array{numerator: float|int|string, denominator: float|int|string}
 */
class PerformanceAssessmentService
{
    public function __construct(
        private readonly PerformanceIndicatorScoringService $scoring,
    ) {}

    /**
     * @param  array<string, IndicatorInput>  $indicatorInputs  keyed by PerformanceIndicator value
     */
    public function save(
        Cooperative $cooperative,
        ReportingPeriod $period,
        array $indicatorInputs,
        ?int $assessedBy = null,
        ?string $notes = null,
        ?string $assessedAt = null,
    ): CooperativePerformanceAssessment {
        foreach (PerformanceIndicator::cases() as $indicator) {
            if (! isset($indicatorInputs[$indicator->value])) {
                throw new InvalidArgumentException("Indikator {$indicator->value} wajib diisi.");
            }
        }

        return DB::transaction(function () use ($cooperative, $period, $indicatorInputs, $assessedBy, $notes, $assessedAt): CooperativePerformanceAssessment {
            /** @var CooperativePerformanceAssessment $assessment */
            $assessment = CooperativePerformanceAssessment::query()->updateOrCreate(
                [
                    'cooperative_id' => $cooperative->id,
                    'reporting_period_id' => $period->id,
                ],
                [
                    'assessed_at' => $assessedAt ?? now()->toDateString(),
                    'assessed_by' => $assessedBy,
                    'notes' => $notes,
                ],
            );

            $credits = [];

            foreach (PerformanceIndicator::cases() as $indicator) {
                $input = $indicatorInputs[$indicator->value];
                $numerator = (float) $input['numerator'];
                $denominator = (float) $input['denominator'];
                $result = $this->scoring->score($indicator, $numerator, $denominator);
                $credits[] = $result['credit_score'];

                $assessment->scores()->updateOrCreate(
                    ['indicator' => $indicator->value],
                    [
                        'numerator' => $numerator,
                        'denominator' => $denominator,
                        'ratio_percent' => $result['ratio_percent'],
                        'credit_score' => $result['credit_score'],
                        'category' => $result['category']->value,
                        'metric_source' => $this->scoring->metricSource()->value,
                        'sort' => $indicator->sort(),
                    ],
                );
            }

            $assessment->update([
                'mvp_score_percent' => $this->scoring->averageScorePercent($credits),
            ]);

            return $assessment->fresh(['scores', 'reportingPeriod', 'assessedBy']);
        });
    }
}
