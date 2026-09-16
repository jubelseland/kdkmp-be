<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Penilaian indikator kinerja MVP (6 rasio) per KDKMP per triwulan.
 */
class CooperativePerformanceAssessment extends Model
{
    protected $fillable = [
        'cooperative_id',
        'reporting_period_id',
        'assessed_at',
        'assessed_by',
        'mvp_score_percent',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'assessed_at' => 'date',
            'mvp_score_percent' => 'decimal:2',
        ];
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function reportingPeriod(): BelongsTo
    {
        return $this->belongsTo(ReportingPeriod::class);
    }

    public function assessedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(CooperativePerformanceScore::class, 'assessment_id')->orderBy('sort');
    }
}
