<?php

namespace App\Models;

use App\Enums\ConditionClassification;
use App\Enums\MetricSource;
use App\Enums\SystemUsageLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot angka KDKMP per triwulan (item 2.5 portal pimpinan).
 * Dipakai dashboard saat periode terkunci agar perbandingan tidak bergeser tiap hari.
 */
class CooperativePeriodSnapshot extends Model
{
    protected $fillable = [
        'cooperative_id',
        'reporting_period_id',
        'cooperative_status',
        'members_count',
        'pengurus_count',
        'pengawas_count',
        'linked_officials_count',
        'business_volume',
        'business_volume_source',
        'assets',
        'assets_source',
        'capital',
        'capital_source',
        'system_usage_level',
        'condition_classification',
        'condition_dimensions',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'members_count' => 'integer',
            'pengurus_count' => 'integer',
            'pengawas_count' => 'integer',
            'linked_officials_count' => 'integer',
            'business_volume' => 'decimal:2',
            'business_volume_source' => MetricSource::class,
            'assets' => 'decimal:2',
            'assets_source' => MetricSource::class,
            'capital' => 'decimal:2',
            'capital_source' => MetricSource::class,
            'system_usage_level' => SystemUsageLevel::class,
            'condition_classification' => ConditionClassification::class,
            'condition_dimensions' => 'array',
            'captured_at' => 'datetime',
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
}
