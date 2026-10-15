<?php

namespace App\Models;

use App\Enums\MonitoringStatus;
use App\Support\MediaUrl;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Hasil monitoring dinas per KDKMP per triwulan (item 2.4 / BA LHP).
 * Input murni dinas — lihat docs/product/portal-pimpinan.md, Prinsip #1.
 */
class CooperativeMonitoring extends Model
{
    public const FOLLOW_UP_DAYS = 90;

    protected $fillable = [
        'cooperative_id',
        'reporting_period_id',
        'status',
        'visit_date',
        'assignment_letter_number',
        'lhp_date',
        'follow_up_due_at',
        'attendees',
        'monev_team',
        'pad_number',
        'business_license_number',
        'npwp',
        'members_male',
        'members_female',
        'bank_name',
        'bank_account_number',
        'bank_account_holder_name',
        'notes',
        'attachment_paths',
        'photo_paths',
        'business_volume_override',
        'assets_override',
        'capital_override',
        'shu_override',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => MonitoringStatus::class,
            'visit_date' => 'date',
            'lhp_date' => 'date',
            'follow_up_due_at' => 'date',
            'attendees' => 'array',
            'monev_team' => 'array',
            'attachment_paths' => 'array',
            'photo_paths' => 'array',
            'members_male' => 'integer',
            'members_female' => 'integer',
            'business_volume_override' => 'decimal:2',
            'assets_override' => 'decimal:2',
            'capital_override' => 'decimal:2',
            'shu_override' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (CooperativeMonitoring $monitoring): void {
            $monitoring->status = self::statusFromVisitDate($monitoring->visit_date);
        });
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function reportingPeriod(): BelongsTo
    {
        return $this->belongsTo(ReportingPeriod::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function findings(): HasMany
    {
        // chaperone: setiap temuan langsung tahu parent-nya (status terlambat butuh follow_up_due_at) tanpa lazy load.
        return $this->hasMany(CooperativeMonitoringFinding::class)
            ->chaperone('monitoring')
            ->orderBy('sort')
            ->orderBy('id');
    }

    public function isDone(): bool
    {
        return $this->status === MonitoringStatus::Sudah;
    }

    public function monevTeamLabel(): ?string
    {
        $names = collect($this->monev_team ?? [])
            ->pluck('name')
            ->filter(fn (mixed $name): bool => filled($name))
            ->values();

        return $names->isEmpty() ? null : $names->implode(', ');
    }

    /**
     * Status monitoring mengikuti tanggal kunjungan:
     * ada tanggal = Sudah, kosong = Belum.
     */
    public static function statusFromVisitDate(mixed $visitDate): MonitoringStatus
    {
        return filled($visitDate) ? MonitoringStatus::Sudah : MonitoringStatus::Belum;
    }

    /**
     * Batas tindak lanjut resmi: 90 hari sejak LHP terbit.
     */
    public static function computeFollowUpDueAt(null|CarbonInterface|string $lhpDate): ?Carbon
    {
        if ($lhpDate === null || $lhpDate === '') {
            return null;
        }

        return Carbon::parse($lhpDate)->startOfDay()->addDays(self::FOLLOW_UP_DAYS);
    }

    public function refreshFollowUpDueAt(): void
    {
        $this->follow_up_due_at = self::computeFollowUpDueAt($this->lhp_date);
    }

    /**
     * URL lampiran BA/LHP (bisa lebih dari satu file).
     *
     * @return list<string>
     */
    public function getAttachmentUrlsAttribute(): array
    {
        return self::mediaUrls($this->attachment_paths);
    }

    /**
     * URL dokumentasi foto kegiatan monitoring.
     *
     * @return list<string>
     */
    public function getPhotoUrlsAttribute(): array
    {
        return self::mediaUrls($this->photo_paths);
    }

    /**
     * @param  array<int, ?string>|null  $paths
     * @return list<string>
     */
    private static function mediaUrls(?array $paths): array
    {
        return collect($paths ?? [])
            ->map(fn (?string $path): ?string => MediaUrl::fromKey($path))
            ->filter()
            ->values()
            ->all();
    }
}
