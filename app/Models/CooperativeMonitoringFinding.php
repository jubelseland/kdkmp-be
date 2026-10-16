<?php

namespace App\Models;

use App\Enums\FollowUpDisplayStatus;
use App\Enums\FollowUpStatus;
use App\Enums\FollowUpSubmissionStatus;
use App\Enums\MonitoringAspect;
use App\Support\MediaUrl;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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

    /**
     * Riwayat pengajuan bukti dari koperasi, terbaru dulu.
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(CooperativeMonitoringFindingSubmission::class)
            ->latest('submitted_at')
            ->latest('id');
    }

    public function latestSubmission(): HasOne
    {
        return $this->hasOne(CooperativeMonitoringFindingSubmission::class)->latestOfMany();
    }

    /**
     * Ada bukti dari koperasi yang belum diverifikasi dinas.
     */
    public function hasPendingSubmission(): bool
    {
        $latest = $this->relationLoaded('latestSubmission')
            ? $this->latestSubmission
            : $this->latestSubmission()->first();

        return $latest?->isPending() ?? false;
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

    /**
     * Koperasi sudah mengirim bukti sebelum/pada batas waktu dan masih menunggu verifikasi dinas.
     * Keterlambatan dihitung dari tanggal kirim, bukan tanggal dinas memverifikasi.
     */
    public function isPendingVerificationOnTime(?CarbonInterface $dueAt = null): bool
    {
        if (! $this->isOpen()) {
            return false;
        }

        $latest = $this->relationLoaded('latestSubmission')
            ? $this->latestSubmission
            : $this->latestSubmission()->first();

        if ($latest?->status !== FollowUpSubmissionStatus::Pending) {
            return false;
        }

        $due = $dueAt ?? $this->monitoring?->follow_up_due_at;

        return $due === null || $latest->submitted_at->toDateString() <= $due->toDateString();
    }

    public function isOverdue(?CarbonInterface $dueAt = null): bool
    {
        if (! $this->isOpen()) {
            return false;
        }

        $due = $dueAt ?? $this->monitoring?->follow_up_due_at;

        return $due !== null
            && $due->lt(Carbon::today())
            && ! $this->isPendingVerificationOnTime($due);
    }

    public function displayStatus(?CarbonInterface $dueAt = null): FollowUpDisplayStatus
    {
        if ($this->isDone()) {
            return FollowUpDisplayStatus::Done;
        }

        if ($this->isPendingVerificationOnTime($dueAt)) {
            return FollowUpDisplayStatus::Submitted;
        }

        if ($this->isOverdue($dueAt)) {
            return FollowUpDisplayStatus::Overdue;
        }

        return FollowUpDisplayStatus::Open;
    }

    /**
     * Versi SQL dari isPendingVerificationOnTime() untuk filter tabel/agregat.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePendingVerificationOnTime(Builder $query): Builder
    {
        return $query
            ->where('cooperative_monitoring_findings.status', FollowUpStatus::Open->value)
            ->whereHas('submissions', fn (Builder $submissionQuery): Builder => $submissionQuery
                ->where('cooperative_monitoring_finding_submissions.status', FollowUpSubmissionStatus::Pending->value)
                ->whereRaw(self::SUBMITTED_ON_TIME_SQL));
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWithoutPendingVerificationOnTime(Builder $query): Builder
    {
        return $query->whereDoesntHave('submissions', fn (Builder $submissionQuery): Builder => $submissionQuery
            ->where('cooperative_monitoring_finding_submissions.status', FollowUpSubmissionStatus::Pending->value)
            ->whereRaw(self::SUBMITTED_ON_TIME_SQL));
    }

    private const SUBMITTED_ON_TIME_SQL = '(
        (select cm.follow_up_due_at from cooperative_monitorings cm where cm.id = cooperative_monitoring_findings.cooperative_monitoring_id) is null
        or date(cooperative_monitoring_finding_submissions.submitted_at) <= (select cm.follow_up_due_at from cooperative_monitorings cm where cm.id = cooperative_monitoring_findings.cooperative_monitoring_id)
    )';
}
