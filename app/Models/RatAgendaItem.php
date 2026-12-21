<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mata acara rapat anggota. Mata acara yang memerlukan keputusan diputuskan dengan musyawarah mufakat
 * atau pemungutan suara; mata acara khusus (mis. perubahan AD/ART) memakai ambang persetujuan khusus.
 */
class RatAgendaItem extends Model
{
    public const CODE_RULES = 'tata_tertib';

    public const CODE_BOARD_REPORT = 'lpj_pengurus';

    public const CODE_SUPERVISOR_REPORT = 'laporan_pengawas';

    public const CODE_FINANCIAL_STATEMENTS = 'laporan_keuangan';

    public const CODE_SHU = 'pembagian_shu';

    public const CODE_WORK_PLAN = 'rencana_kerja';

    public const METHOD_CONSENSUS = 'musyawarah';

    public const METHOD_VOTING = 'voting';

    public const VOTING_OPEN = 'open';

    public const VOTING_CLOSED = 'closed';

    public const CHOICE_FOR = 'for';

    public const CHOICE_AGAINST = 'against';

    public const CHOICE_ABSTAIN = 'abstain';

    public const RESULT_APPROVED = 'approved';

    public const RESULT_REJECTED = 'rejected';

    /** Ambang bawaan mata acara khusus: dua pertiga dari anggota yang hadir. */
    public const DEFAULT_SPECIAL_THRESHOLD = 66.67;

    protected $fillable = [
        'rat_meeting_id',
        'order',
        'code',
        'title',
        'description',
        'requires_decision',
        'is_special_decision',
        'special_threshold_percentage',
        'decision_method',
        'present_count',
        'votes_for',
        'votes_against',
        'votes_abstain',
        'result',
        'minutes',
        'decided_at',
        'decided_by',
        'voting_status',
        'voting_opened_at',
        'voting_closed_at',
        'ballots_for',
        'ballots_against',
        'ballots_abstain',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'requires_decision' => 'boolean',
            'is_special_decision' => 'boolean',
            'special_threshold_percentage' => 'decimal:2',
            'present_count' => 'integer',
            'votes_for' => 'integer',
            'votes_against' => 'integer',
            'votes_abstain' => 'integer',
            'decided_at' => 'datetime',
            'voting_opened_at' => 'datetime',
            'voting_closed_at' => 'datetime',
            'ballots_for' => 'integer',
            'ballots_against' => 'integer',
            'ballots_abstain' => 'integer',
        ];
    }

    /** Kolom susunan acara yang terkunci setelah rapat diumumkan. */
    public const STRUCTURE_ATTRIBUTES = ['rat_meeting_id', 'order', 'code', 'title', 'description', 'requires_decision', 'is_special_decision', 'special_threshold_percentage'];

    protected static function booted(): void
    {
        $assertDraft = function (RatAgendaItem $item): void {
            $meeting = $item->meeting()->first();

            if ($meeting && ! $meeting->isDraft()) {
                throw new \LogicException('Susunan mata acara tidak dapat diubah setelah rapat diumumkan.');
            }
        };

        static::creating($assertDraft);
        static::deleting($assertDraft);
        static::updating(function (RatAgendaItem $item) use ($assertDraft): void {
            if (array_intersect(array_keys($item->getDirty()), self::STRUCTURE_ATTRIBUTES) !== []) {
                $assertDraft($item);
            }
        });
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(RatMeeting::class, 'rat_meeting_id');
    }

    public function voteReceipts(): HasMany
    {
        return $this->hasMany(RatVoteReceipt::class, 'rat_agenda_item_id');
    }

    public function isVotingOpen(): bool
    {
        return $this->voting_status === self::VOTING_OPEN;
    }

    public function decidedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isDecided(): bool
    {
        return $this->result !== null;
    }

    public function isApproved(): bool
    {
        return $this->result === self::RESULT_APPROVED;
    }

    public function resultLabel(): ?string
    {
        return match ($this->result) {
            self::RESULT_APPROVED => 'Disetujui',
            self::RESULT_REJECTED => 'Ditolak',
            default => null,
        };
    }
}
