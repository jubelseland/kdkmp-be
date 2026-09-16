<?php

namespace App\Services\Pimpinan;

use App\Enums\HealthCategory;
use App\Enums\MetricSource;
use App\Enums\PerformanceIndicator;
use InvalidArgumentException;

/**
 * Hitung rasio, nilai kredit, dan kategori untuk 6 indikator MVP.
 */
class PerformanceIndicatorScoringService
{
    /**
     * @return array{
     *     ratio_percent: float,
     *     credit_score: int,
     *     category: HealthCategory,
     *     score_percent: float
     * }
     */
    public function score(PerformanceIndicator $indicator, float $numerator, float $denominator): array
    {
        if ($denominator == 0.0) {
            throw new InvalidArgumentException('Penyebut tidak boleh 0.');
        }

        $ratioPercent = ($numerator / $denominator) * 100;
        $credit = $indicator->creditFromRatio($ratioPercent);
        $category = HealthCategory::fromCredit($credit);

        return [
            'ratio_percent' => round($ratioPercent, 4),
            'credit_score' => $credit,
            'category' => $category,
            'score_percent' => round(((5 - $credit) / 4) * 100, 2),
        ];
    }

    /**
     * @param  list<int>  $credits
     */
    public function averageScorePercent(array $credits): float
    {
        if ($credits === []) {
            return 0.0;
        }

        $sum = array_sum(array_map(
            fn (int $credit): float => ((5 - $credit) / 4) * 100,
            $credits,
        ));

        return round($sum / count($credits), 2);
    }

    public function metricSource(): MetricSource
    {
        return MetricSource::Manual;
    }
}
