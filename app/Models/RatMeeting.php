<?php

namespace App\Models;

use App\Enums\RatMeetingMode;
use App\Enums\RatMeetingStatus;
use App\Enums\RatMeetingType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Rapat Anggota Tahunan (RAT) atau Rapat Anggota Luar Biasa satu koperasi.
 */
class RatMeeting extends Model
{
    use SoftDeletes;

    /** Kolom yang tidak boleh berubah setelah rapat diumumkan, karena bahannya sudah dibekukan. */
    public const FROZEN_ATTRIBUTES = ['cooperative_id', 'fiscal_year', 'shu_period_id', 'meeting_type', 'board_report_path', 'supervisor_report_path', 'work_plan_path'];

    protected $fillable = [
        'cooperative_id',
        'fiscal_year',
        'shu_period_id',
        'meeting_type',
        'mode',
        'title',
        'scheduled_at',
        'location',
        'online_url',
        'board_report_path',
        'supervisor_report_path',
        'work_plan_path',
        'status',
        'announced_at',
        'announced_by',
        'cancelled_at',
        'cancellation_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'meeting_type' => RatMeetingType::class,
            'mode' => RatMeetingMode::class,
            'status' => RatMeetingStatus::class,
            'scheduled_at' => 'datetime',
            'announced_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (RatMeeting $meeting): void {
            if ($meeting->getOriginal('status') === RatMeetingStatus::Draft || $meeting->getOriginal('status') === null) {
                return;
            }

            $changed = array_intersect(array_keys($meeting->getDirty()), self::FROZEN_ATTRIBUTES);

            if ($changed !== []) {
                throw new \LogicException('Rapat sudah diumumkan dan bahannya dibekukan; tahun buku, periode SHU, jenis rapat, dan dokumen laporan tidak dapat diubah.');
            }
        });
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function shuPeriod(): BelongsTo
    {
        return $this->belongsTo(ShuPeriod::class);
    }

    public function announcedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'announced_by');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(RatMeetingMaterial::class);
    }

    public function isDraft(): bool
    {
        return $this->status === RatMeetingStatus::Draft;
    }

    public function isAnnual(): bool
    {
        return $this->meeting_type === RatMeetingType::Annual;
    }

    public function fiscalYearStart(): CarbonImmutable
    {
        return CarbonImmutable::create($this->fiscal_year, 1, 1)->startOfDay();
    }

    public function fiscalYearEnd(): CarbonImmutable
    {
        return CarbonImmutable::create($this->fiscal_year, 12, 31)->startOfDay();
    }
}
