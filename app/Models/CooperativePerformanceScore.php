<?php

namespace App\Models;

use App\Enums\HealthCategory;
use App\Enums\MetricSource;
use App\Enums\PerformanceIndicator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CooperativePerformanceScore extends Model
{
    protected $fillable = [
        'assessment_id',
        'indicator',
        'numerator',
        'denominator',
        'ratio_percent',
        'credit_score',
        'category',
        'metric_source',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'indicator' => PerformanceIndicator::class,
            'numerator' => 'decimal:2',
            'denominator' => 'decimal:2',
            'ratio_percent' => 'decimal:4',
            'credit_score' => 'integer',
            'category' => HealthCategory::class,
            'metric_source' => MetricSource::class,
            'sort' => 'integer',
        ];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(CooperativePerformanceAssessment::class, 'assessment_id');
    }

    /**
     * Skor persen komponen: (5 − nilai kredit) / 4 × 100.
     */
    public function scorePercent(): float
    {
        return ((5 - $this->credit_score) / 4) * 100;
    }
}
