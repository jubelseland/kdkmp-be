<?php

namespace App\Services;

use App\Enums\RatMeetingStatus;
use App\Models\RatAgendaItem;
use App\Models\RatMeeting;
use Illuminate\Support\Collection;

/**
 * Susunan mata acara rapat anggota dan pencatatan keputusannya.
 *
 * Aturan keputusan: musyawarah mufakat dicatat langsung hasilnya. Pemungutan suara biasa disetujui bila
 * suara setuju lebih banyak dari tidak setuju; mata acara khusus disetujui bila suara setuju mencapai
 * ambang persentase dari anggota yang hadir (bawaan dua pertiga).
 */
class RatAgendaService
{
    /**
     * @return list<array{code: ?string, title: string, requires_decision: bool}>
     */
    public function defaultAnnualAgenda(): array
    {
        return [
            ['code' => null, 'title' => 'Pembukaan', 'requires_decision' => false],
            ['code' => RatAgendaItem::CODE_RULES, 'title' => 'Pengesahan tata tertib rapat', 'requires_decision' => true],
            ['code' => RatAgendaItem::CODE_BOARD_REPORT, 'title' => 'Laporan pertanggungjawaban pengurus', 'requires_decision' => true],
            ['code' => RatAgendaItem::CODE_SUPERVISOR_REPORT, 'title' => 'Laporan hasil pengawasan', 'requires_decision' => false],
            ['code' => RatAgendaItem::CODE_FINANCIAL_STATEMENTS, 'title' => 'Pengesahan laporan keuangan tahun buku', 'requires_decision' => true],
            ['code' => RatAgendaItem::CODE_SHU, 'title' => 'Penetapan pembagian SHU', 'requires_decision' => true],
            ['code' => RatAgendaItem::CODE_WORK_PLAN, 'title' => 'Pengesahan rencana kerja dan RAPB tahun berikutnya', 'requires_decision' => true],
            ['code' => null, 'title' => 'Lain-lain', 'requires_decision' => false],
            ['code' => null, 'title' => 'Penutup', 'requires_decision' => false],
        ];
    }

    /**
     * Isi mata acara bawaan RAT tahunan bila rapat masih draf dan belum punya mata acara.
     *
     * @return int jumlah mata acara yang dibuat
     */
    public function createDefaultAgenda(RatMeeting $meeting): int
    {
        if (! $meeting->isDraft() || ! $meeting->isAnnual() || $meeting->agendaItems()->exists()) {
            return 0;
        }

        foreach ($this->defaultAnnualAgenda() as $index => $item) {
            $meeting->agendaItems()->create([...$item, 'order' => $index + 1]);
        }

        return count($this->defaultAnnualAgenda());
    }

    /**
     * @param  array{method: string, result?: ?string, votes_for?: ?int, votes_against?: ?int, votes_abstain?: ?int, minutes?: ?string}  $decision
     *
     * @throws \Exception
     */
    public function recordDecision(RatAgendaItem $item, array $decision, ?int $decidedBy = null): RatAgendaItem
    {
        $meeting = $item->loadMissing('meeting')->meeting;

        if ($meeting->status !== RatMeetingStatus::InProgress) {
            throw new \Exception('Keputusan hanya dapat dicatat saat rapat berlangsung.');
        }

        if (! $item->requires_decision) {
            throw new \Exception("Mata acara \"{$item->title}\" tidak memerlukan keputusan.");
        }

        if ($item->isVotingOpen()) {
            throw new \Exception('Voting elektronik sedang dibuka. Tutup atau batalkan voting terlebih dahulu.');
        }

        $present = app(RatAttendanceService::class)->quorum($meeting)['present'];
        $attributes = [
            'decision_method' => $decision['method'],
            'present_count' => $present,
            'minutes' => $decision['minutes'] ?? $item->minutes,
            'decided_at' => now(),
            'decided_by' => $decidedBy,
        ];

        if ($decision['method'] === RatAgendaItem::METHOD_CONSENSUS) {
            if (! in_array($decision['result'] ?? null, [RatAgendaItem::RESULT_APPROVED, RatAgendaItem::RESULT_REJECTED], true)) {
                throw new \Exception('Hasil musyawarah harus dipilih: disetujui atau ditolak.');
            }

            $item->update([...$attributes, 'votes_for' => null, 'votes_against' => null, 'votes_abstain' => null, 'result' => $decision['result']]);

            return $item->refresh();
        }

        if ($decision['method'] !== RatAgendaItem::METHOD_VOTING) {
            throw new \Exception('Cara pengambilan keputusan tidak dikenal.');
        }

        $for = (int) ($decision['votes_for'] ?? 0);
        $against = (int) ($decision['votes_against'] ?? 0);
        $abstain = (int) ($decision['votes_abstain'] ?? 0);
        $total = $for + $against + $abstain;

        if (min($for, $against, $abstain) < 0) {
            throw new \Exception('Jumlah suara tidak boleh negatif.');
        }

        if ($total === 0) {
            throw new \Exception('Belum ada suara yang dicatat.');
        }

        if ($total > $present) {
            throw new \Exception("Jumlah suara ({$total}) melebihi anggota yang hadir ({$present}).");
        }

        $item->update([
            ...$attributes,
            'votes_for' => $for,
            'votes_against' => $against,
            'votes_abstain' => $abstain,
            'result' => $this->votingResult($item, $for, $against, $present),
        ]);

        return $item->refresh();
    }

    /**
     * @throws \Exception
     */
    public function recordMinutes(RatAgendaItem $item, ?string $minutes): RatAgendaItem
    {
        if ($item->loadMissing('meeting')->meeting->status !== RatMeetingStatus::InProgress) {
            throw new \Exception('Notulen hanya dapat dicatat saat rapat berlangsung.');
        }

        $item->update(['minutes' => $minutes]);

        return $item->refresh();
    }

    /**
     * Mata acara yang memerlukan keputusan tetapi belum diputuskan.
     *
     * @return Collection<int, RatAgendaItem>
     */
    public function pendingDecisions(RatMeeting $meeting): Collection
    {
        return $meeting->agendaItems()
            ->where('requires_decision', true)
            ->whereNull('result')
            ->get();
    }

    /**
     * Jumlah suara setuju minimum agar mata acara khusus disetujui.
     */
    public function requiredSpecialVotes(RatAgendaItem $item, int $present): int
    {
        $threshold = (float) ($item->special_threshold_percentage ?? RatAgendaItem::DEFAULT_SPECIAL_THRESHOLD);

        for ($votes = 0; $votes <= $present; $votes++) {
            if ($present > 0 && round($votes / $present * 100, 2) >= $threshold) {
                return $votes;
            }
        }

        return $present + 1;
    }

    protected function votingResult(RatAgendaItem $item, int $for, int $against, int $present): string
    {
        $approved = $item->is_special_decision
            ? $for >= $this->requiredSpecialVotes($item, $present)
            : $for > $against;

        return $approved ? RatAgendaItem::RESULT_APPROVED : RatAgendaItem::RESULT_REJECTED;
    }
}
