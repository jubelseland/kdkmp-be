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
    public const FROZEN_ATTRIBUTES = ['cooperative_id', 'fiscal_year', 'shu_period_id', 'meeting_type', 'board_report_path', 'supervisor_report_path', 'work_plan_path', 'quorum_percentage', 'adjourned_quorum_percentage'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'draft',
        'quorum_percentage' => 50,
        'session_number' => 1,
    ];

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
        'quorum_percentage',
        'adjourned_quorum_percentage',
        'board_report_path',
        'supervisor_report_path',
        'work_plan_path',
        'status',
        'session_number',
        'announced_at',
        'announced_by',
        'started_at',
        'started_by',
        'ratified_at',
        'ratified_by',
        'meeting_date',
        'chairperson_name',
        'secretary_name',
        'ratification_outcome',
        'first_session_scheduled_at',
        'first_session_present_count',
        'adjourned_at',
        'adjournment_reason',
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
            'quorum_percentage' => 'decimal:2',
            'adjourned_quorum_percentage' => 'decimal:2',
            'session_number' => 'integer',
            'started_at' => 'datetime',
            'ratified_at' => 'datetime',
            'meeting_date' => 'date',
            'ratification_outcome' => 'array',
            'first_session_scheduled_at' => 'datetime',
            'first_session_present_count' => 'integer',
            'adjourned_at' => 'datetime',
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

    public function agendaItems(): HasMany
    {
        return $this->hasMany(RatAgendaItem::class)->orderBy('order');
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(RatMeetingAttendee::class);
    }

    public function startedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function isRatified(): bool
    {
        return $this->status === RatMeetingStatus::Ratified;
    }

    public function isAdjourned(): bool
    {
        return $this->session_number > 1;
    }

    /**
     * Ambang kuorum sesi yang berjalan; null berarti tanpa batas minimum (rapat lanjutan setelah ditunda).
     */
    public function activeQuorumPercentage(): ?float
    {
        if (! $this->isAdjourned()) {
            return (float) $this->quorum_percentage;
        }

        return $this->adjourned_quorum_percentage === null ? null : (float) $this->adjourned_quorum_percentage;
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
