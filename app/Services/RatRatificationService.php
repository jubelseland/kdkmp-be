<?php

namespace App\Services;

use App\Enums\RatMeetingStatus;
use App\Models\RatAgendaItem;
use App\Models\RatMeeting;
use Illuminate\Support\Facades\DB;

/**
 * Pengesahan RAT: menutup rapat yang berlangsung dan menjalankan tindak lanjut sesuai keputusan.
 *
 * - Mata acara SHU disetujui: tanggal RAT diisi ke periode SHU, SHU dibagikan, dan jurnal pembagiannya dibuat
 *   (tetap draft). Bila ditolak, SHU tidak dibagikan dan rapat tetap dapat disahkan.
 * - Laporan keuangan disetujui: dua belas bulan tahun buku dikunci.
 */
class RatRatificationService
{
    public const SHU_DISTRIBUTED = 'distributed';

    public const SHU_ALREADY_DISTRIBUTED = 'already_distributed';

    public const SHU_REJECTED = 'rejected';

    public const SHU_NO_AMOUNT = 'no_amount';

    public const SHU_NOT_ON_AGENDA = 'not_on_agenda';

    public function __construct(
        protected RatAgendaService $agenda,
        protected AccountingPeriodLockService $locks,
        protected ShuDistributionService $distribution,
        protected ShuJournalService $shuJournals,
    ) {}

    /**
     * Hal yang menghalangi pengesahan.
     *
     * @return list<string>
     */
    public function blockers(RatMeeting $meeting): array
    {
        $blockers = [];

        if ($meeting->status !== RatMeetingStatus::InProgress) {
            $blockers[] = 'Rapat belum berlangsung atau sudah selesai.';

            return $blockers;
        }

        $pending = $this->agenda->pendingDecisions($meeting);

        if ($pending->isNotEmpty()) {
            $blockers[] = $pending->count().' mata acara belum diputuskan: '.$pending->pluck('title')->implode('; ').'.';
        }

        return $blockers;
    }

    /**
     * @throws \Exception
     */
    public function ratify(RatMeeting $meeting, string $chairperson, string $secretary, ?int $ratifiedBy = null): RatMeeting
    {
        $blockers = $this->blockers($meeting);

        if ($blockers !== []) {
            throw new \Exception('Rapat belum dapat disahkan. '.implode(' ', $blockers));
        }

        return DB::transaction(function () use ($meeting, $chairperson, $secretary, $ratifiedBy): RatMeeting {
            $meetingDate = ($meeting->started_at ?? now())->toDateString();
            $outcome = ['shu' => ['status' => self::SHU_NOT_ON_AGENDA], 'locked_months' => 0];

            if ($meeting->isAnnual()) {
                $outcome['shu'] = $this->followUpShu($meeting, $meetingDate, $ratifiedBy);
                $outcome['locked_months'] = $this->followUpFinancialStatements($meeting, $ratifiedBy);
            }

            $meeting->update([
                'status' => RatMeetingStatus::Ratified,
                'ratified_at' => now(),
                'ratified_by' => $ratifiedBy,
                'meeting_date' => $meetingDate,
                'chairperson_name' => $chairperson,
                'secretary_name' => $secretary,
                'ratification_outcome' => $outcome,
            ]);

            return $meeting->refresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function followUpShu(RatMeeting $meeting, string $meetingDate, ?int $userId): array
    {
        $item = $meeting->agendaItems()->where('code', RatAgendaItem::CODE_SHU)->first();

        if (! $item) {
            return ['status' => self::SHU_NOT_ON_AGENDA];
        }

        if (! $item->isApproved()) {
            return ['status' => self::SHU_REJECTED];
        }

        $period = app(RatReadinessService::class)->resolveShuPeriod($meeting);

        if (! $period) {
            throw new \Exception('Periode SHU tahun buku tidak ditemukan; pembagian SHU tidak dapat dijalankan.');
        }

        $period->update(['rat_date' => $meetingDate]);

        if ($period->status === 'distributed') {
            return ['status' => self::SHU_ALREADY_DISTRIBUTED, 'shu_period_id' => $period->id];
        }

        if ((float) $period->shu_amount <= 0) {
            return ['status' => self::SHU_NO_AMOUNT, 'shu_period_id' => $period->id];
        }

        $result = $this->distribution->distributeShu($period, $userId);
        $journal = $this->shuJournals->createDistributionJournal($period->refresh(), $userId);

        return [
            'status' => self::SHU_DISTRIBUTED,
            'shu_period_id' => $period->id,
            'members_paid' => $result['distributed'],
            'journal_number' => $journal?->journal_number,
        ];
    }

    protected function followUpFinancialStatements(RatMeeting $meeting, ?int $userId): int
    {
        $item = $meeting->agendaItems()->where('code', RatAgendaItem::CODE_FINANCIAL_STATEMENTS)->first();

        if (! $item?->isApproved()) {
            return 0;
        }

        foreach (range(1, 12) as $month) {
            $this->locks->lock((int) $meeting->cooperative_id, (int) $meeting->fiscal_year, $month, "Dikunci setelah RAT tahun buku {$meeting->fiscal_year} disahkan.", $userId);
        }

        return 12;
    }
}
