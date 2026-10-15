<?php

namespace App\Models;

use App\Enums\FollowUpSubmissionStatus;
use App\Support\MediaUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu pengajuan bukti tindak lanjut dari koperasi untuk satu rekomendasi.
 */
class CooperativeMonitoringFindingSubmission extends Model
{
    protected $fillable = [
        'cooperative_monitoring_finding_id',
        'file_paths',
        'file_names',
        'notes',
        'status',
        'submitted_by',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
    ];

    protected function casts(): array
    {
        return [
            'file_paths' => 'array',
            'file_names' => 'array',
            'status' => FollowUpSubmissionStatus::class,
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(CooperativeMonitoringFinding::class, 'cooperative_monitoring_finding_id');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === FollowUpSubmissionStatus::Pending;
    }

    /**
     * @return list<array{url: string, name: string}>
     */
    public function files(): array
    {
        return collect($this->file_paths ?? [])
            ->filter()
            ->values()
            ->map(fn (string $path, int $index): array => [
                'url' => (string) MediaUrl::fromKey($path),
                'name' => $this->file_names[$path] ?? 'Bukti '.($index + 1),
            ])
            ->all();
    }
}
