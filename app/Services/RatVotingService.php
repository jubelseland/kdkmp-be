<?php

namespace App\Services;

use App\Enums\RatMeetingStatus;
use App\Models\RatAgendaItem;
use App\Models\RatMeetingAttendee;
use App\Models\RatVoteReceipt;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Pemungutan suara elektronik per mata acara. Suara bersifat rahasia: yang dicatat hanya siapa yang sudah
 * memilih (bukti) dan jumlah suara per pilihan, tanpa menghubungkan pilihan dengan pemilihnya. Jumlah per
 * pilihan baru dipakai setelah voting ditutup, saat keputusan dicatat lewat RatAgendaService.
 */
class RatVotingService
{
    /**
     * @throws \Exception
     */
    public function open(RatAgendaItem $item): RatAgendaItem
    {
        return DB::transaction(function () use ($item): RatAgendaItem {
            $item = RatAgendaItem::query()->lockForUpdate()->findOrFail($item->id);
            $meeting = $item->meeting()->first();

            if ($meeting->status !== RatMeetingStatus::InProgress) {
                throw new \Exception('Voting hanya dapat dibuka saat rapat berlangsung.');
            }

            if (! $item->requires_decision) {
                throw new \Exception("Mata acara \"{$item->title}\" tidak memerlukan keputusan.");
            }

            if ($item->isDecided()) {
                throw new \Exception("Mata acara \"{$item->title}\" sudah diputuskan.");
            }

            if ($item->isVotingOpen()) {
                throw new \Exception('Voting mata acara ini sudah dibuka.');
            }

            $other = $meeting->agendaItems()->where('voting_status', RatAgendaItem::VOTING_OPEN)->first();

            if ($other) {
                throw new \Exception("Voting \"{$other->title}\" masih dibuka. Tutup atau batalkan dulu.");
            }

            $item->voteReceipts()->delete();
            $item->update([
                'voting_status' => RatAgendaItem::VOTING_OPEN,
                'voting_opened_at' => now(),
                'voting_closed_at' => null,
                'ballots_for' => 0,
                'ballots_against' => 0,
                'ballots_abstain' => 0,
            ]);

            return $item->refresh();
        });
    }

    /**
     * Berikan suara. Hanya peserta yang sudah hadir, satu suara per mata acara.
     *
     * @throws \Exception
     */
    public function castVote(RatAgendaItem $item, RatMeetingAttendee $attendee, string $choice): void
    {
        $column = match ($choice) {
            RatAgendaItem::CHOICE_FOR => 'ballots_for',
            RatAgendaItem::CHOICE_AGAINST => 'ballots_against',
            RatAgendaItem::CHOICE_ABSTAIN => 'ballots_abstain',
            default => throw new \Exception('Pilihan suara tidak dikenal.'),
        };

        DB::transaction(function () use ($item, $attendee, $column): void {
            $item = RatAgendaItem::query()->lockForUpdate()->findOrFail($item->id);

            if (! $item->isVotingOpen()) {
                throw new \Exception('Voting untuk mata acara ini tidak sedang dibuka.');
            }

            if ($attendee->rat_meeting_id !== $item->rat_meeting_id || ! $attendee->fresh()->isPresent()) {
                throw new \Exception('Hanya anggota yang hadir dalam rapat ini yang dapat memberikan suara.');
            }

            try {
                RatVoteReceipt::create([
                    'rat_agenda_item_id' => $item->id,
                    'rat_meeting_attendee_id' => $attendee->id,
                    'voted_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new \Exception('Anda sudah memberikan suara pada mata acara ini.');
            }

            $item->increment($column);
        });
    }

    /**
     * Tutup voting dan catat keputusan dari jumlah suara yang masuk.
     *
     * @throws \Exception
     */
    public function close(RatAgendaItem $item, ?int $decidedBy = null): RatAgendaItem
    {
        return DB::transaction(function () use ($item, $decidedBy): RatAgendaItem {
            $item = RatAgendaItem::query()->lockForUpdate()->findOrFail($item->id);

            if (! $item->isVotingOpen()) {
                throw new \Exception('Voting untuk mata acara ini tidak sedang dibuka.');
            }

            $item->update(['voting_status' => RatAgendaItem::VOTING_CLOSED, 'voting_closed_at' => now()]);

            return app(RatAgendaService::class)->recordDecision($item, [
                'method' => RatAgendaItem::METHOD_VOTING,
                'votes_for' => $item->ballots_for,
                'votes_against' => $item->ballots_against,
                'votes_abstain' => $item->ballots_abstain,
            ], $decidedBy);
        });
    }

    /**
     * Batalkan voting yang sedang dibuka; semua suara yang sudah masuk dibuang.
     *
     * @throws \Exception
     */
    public function cancel(RatAgendaItem $item): RatAgendaItem
    {
        return DB::transaction(function () use ($item): RatAgendaItem {
            $item = RatAgendaItem::query()->lockForUpdate()->findOrFail($item->id);

            if (! $item->isVotingOpen()) {
                throw new \Exception('Voting untuk mata acara ini tidak sedang dibuka.');
            }

            $item->voteReceipts()->delete();
            $item->update([
                'voting_status' => null,
                'voting_opened_at' => null,
                'ballots_for' => 0,
                'ballots_against' => 0,
                'ballots_abstain' => 0,
            ]);

            return $item->refresh();
        });
    }

    public function hasVoted(RatAgendaItem $item, RatMeetingAttendee $attendee): bool
    {
        return $item->voteReceipts()->where('rat_meeting_attendee_id', $attendee->id)->exists();
    }

    /**
     * Partisipasi selama voting berjalan (tanpa menampilkan jumlah per pilihan).
     *
     * @return array{voted: int, present: int}
     */
    public function turnout(RatAgendaItem $item): array
    {
        return [
            'voted' => $item->voteReceipts()->count(),
            'present' => app(RatAttendanceService::class)->quorum($item->loadMissing('meeting')->meeting)['present'],
        ];
    }
}
