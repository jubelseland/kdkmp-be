<?php

namespace App\Models;

use App\Enums\FollowUpDisplayStatus;
use App\Enums\FollowUpStatus;
use App\Enums\MonitoringAspect;
use App\Support\MediaUrl;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Satu poin temuan/rekomendasi dari BA LHP, dengan status tindak lanjut.
 */
class CooperativeMonitoringFinding extends Model
{
    protected $fillable = [
        'cooperative_monitoring_id',
        'aspect',
        'finding',
        'recommendation',
        'status',
        'completed_at',
        'completed_by',
        'evidence_path',
        'evidence_original_name',
        'evidence_notes',
        'evidence_uploaded_at',
        'evidence_uploaded_by',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'aspect' => MonitoringAspect::class,
            'status' => FollowUpStatus::class,
            'completed_at' => 'date',
            'evidence_uploaded_at' => 'datetime',
            'sort' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $finding): void {
            if ($finding->isDirty('evidence_path')) {
                if (filled($finding->evidence_path)) {
                    $finding->evidence_uploaded_at ??= now();
                    $finding->evidence_uploaded_by ??= Auth::id();
                    $finding->evidence_original_name ??= basename((string) $finding->evidence_path);
                } else {
                    $finding->evidence_original_name = null;
                    $finding->evidence_notes = null;
                    $finding->evidence_uploaded_at = null;
                    $finding->evidence_uploaded_by = null;
                }
            }

            if ($finding->status === FollowUpStatus::Done) {
                $finding->completed_at ??= Carbon::today();
                $finding->completed_by ??= Auth::id();

                return;
            }

            $finding->completed_at = null;
            $finding->completed_by = null;
        });
    }

    public function monitoring(): BelongsTo
    {
        return $this->belongsTo(CooperativeMonitoring::class, 'cooperative_monitoring_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function evidenceUploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evidence_uploaded_by');
    }

    public function hasEvidence(): bool
    {
        return filled($this->evidence_path);
    }

    public function getEvidenceUrlAttribute(): ?string
    {
        return MediaUrl::fromKey($this->evidence_path);
    }

    public function isOpen(): bool
    {
        return $this->status === FollowUpStatus::Open;
    }

    public function isDone(): bool
    {
        return $this->status === FollowUpStatus::Done;
    }

    public function isOverdue(?CarbonInterface $dueAt = null): bool
    {
        if (! $this->isOpen()) {
            return false;
        }

        $due = $dueAt ?? $this->monitoring?->follow_up_due_at;

        return $due !== null && $due->lt(Carbon::today());
    }

    public function displayStatus(?CarbonInterface $dueAt = null): FollowUpDisplayStatus
    {
        if ($this->isDone()) {
            return FollowUpDisplayStatus::Done;
        }

        if ($this->isOverdue($dueAt)) {
            return FollowUpDisplayStatus::Overdue;
        }

        return FollowUpDisplayStatus::Open;
    }
}
