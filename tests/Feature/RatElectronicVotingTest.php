<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\RatAgendaItem;
use App\Models\RatMeeting;
use App\Services\RatAgendaService;
use App\Services\RatAttendanceService;
use App\Services\RatMaterialService;
use App\Services\RatVotingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Uji Voting', 'slug' => 'koperasi-uji-voting-'.uniqid(), 'village_id' => null,
        'status' => 'active', 'type' => CooperativeType::Umum,
    ]);

    $this->voting = app(RatVotingService::class);

    // Rapat luar biasa berlangsung: $members anggota berhak, $present di antaranya sudah hadir; dua mata acara.
    $this->inProgress = function (int $members, int $present): RatMeeting {
        foreach (range(1, $members) as $i) {
            Member::create([
                'cooperative_id' => $this->cooperative->id, 'full_name' => "Anggota {$i}", 'member_number' => sprintf('M-%03d', $i),
                'membership_status' => 'active', 'phone' => '0812'.random_int(10000000, 99999999),
            ]);
        }

        $meeting = RatMeeting::create([
            'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'luar_biasa',
            'mode' => 'hibrida', 'title' => 'RALB', 'scheduled_at' => '2027-03-15 09:00:00',
        ]);
        $meeting->agendaItems()->create(['order' => 1, 'title' => 'Pinjaman bank', 'requires_decision' => true]);
        $meeting->agendaItems()->create(['order' => 2, 'title' => 'Perubahan AD/ART', 'requires_decision' => true, 'is_special_decision' => true]);
        $meeting->agendaItems()->create(['order' => 3, 'title' => 'Penutup', 'requires_decision' => false]);

        $meeting = app(RatMaterialService::class)->announce($meeting);
        $attendance = app(RatAttendanceService::class);
        $meeting->attendees()->take($present)->get()->each(fn ($attendee) => $attendance->checkIn($attendee));
        $attendance->start($meeting->fresh());

        return $meeting->fresh();
    };
});

it('membuka voting, menerima suara rahasia, lalu menutup dan mencatat keputusan', function (): void {
    $meeting = ($this->inProgress)(4, 3);
    $item = $meeting->agendaItems()->where('order', 1)->first();
    [$a, $b, $c] = $meeting->attendees()->where('status', 'present')->get()->all();

    $this->voting->open($item);
    $this->voting->castVote($item, $a, RatAgendaItem::CHOICE_FOR);
    $this->voting->castVote($item, $b, RatAgendaItem::CHOICE_FOR);
    $this->voting->castVote($item, $c, RatAgendaItem::CHOICE_AGAINST);

    expect($this->voting->turnout($item->fresh()))->toBe(['voted' => 3, 'present' => 3]);

    $decided = $this->voting->close($item->fresh());

    expect($decided)
        ->result->toBe(RatAgendaItem::RESULT_APPROVED)
        ->decision_method->toBe(RatAgendaItem::METHOD_VOTING)
        ->votes_for->toBe(2)
        ->votes_against->toBe(1)
        ->voting_status->toBe(RatAgendaItem::VOTING_CLOSED);
});

it('tidak menyimpan pilihan suara yang dapat dihubungkan dengan pemilihnya', function (): void {
    $meeting = ($this->inProgress)(2, 2);
    $item = $meeting->agendaItems()->where('order', 1)->first();
    $attendee = $meeting->attendees()->first();

    $this->voting->open($item);
    $this->voting->castVote($item, $attendee, RatAgendaItem::CHOICE_AGAINST);

    expect(Schema::getColumnListing('rat_vote_receipts'))->not->toContain('choice')
        ->and($this->voting->hasVoted($item, $attendee))->toBeTrue();
});

it('menolak suara ganda, peserta belum hadir, dan peserta rapat lain', function (): void {
    $meeting = ($this->inProgress)(3, 2);
    $item = $meeting->agendaItems()->where('order', 1)->first();
    $present = $meeting->attendees()->where('status', 'present')->first();
    $absent = $meeting->attendees()->where('status', '!=', 'present')->first();

    $this->voting->open($item);
    $this->voting->castVote($item, $present, RatAgendaItem::CHOICE_FOR);

    expect(fn () => $this->voting->castVote($item, $present, RatAgendaItem::CHOICE_FOR))->toThrow(Exception::class, 'sudah memberikan suara')
        ->and(fn () => $this->voting->castVote($item, $absent, RatAgendaItem::CHOICE_FOR))->toThrow(Exception::class, 'yang hadir')
        ->and(fn () => $this->voting->castVote($item, $present, 'ragu'))->toThrow(Exception::class, 'tidak dikenal');

    expect($item->fresh()->ballots_for)->toBe(1);
});

it('menolak suara bila voting belum atau sudah tidak dibuka', function (): void {
    $meeting = ($this->inProgress)(2, 2);
    $item = $meeting->agendaItems()->where('order', 1)->first();
    $attendee = $meeting->attendees()->first();

    expect(fn () => $this->voting->castVote($item, $attendee, RatAgendaItem::CHOICE_FOR))->toThrow(Exception::class, 'tidak sedang dibuka');

    $this->voting->open($item);
    $this->voting->castVote($item, $attendee, RatAgendaItem::CHOICE_FOR);
    $this->voting->close($item->fresh());

    expect(fn () => $this->voting->castVote($item->fresh(), $meeting->attendees()->skip(1)->first(), RatAgendaItem::CHOICE_FOR))
        ->toThrow(Exception::class, 'tidak sedang dibuka');
});

it('hanya satu voting terbuka dalam satu waktu dan mata acara tanpa keputusan ditolak', function (): void {
    $meeting = ($this->inProgress)(2, 2);
    [$first, $second, $closing] = $meeting->agendaItems()->get()->all();

    $this->voting->open($first);

    expect(fn () => $this->voting->open($second))->toThrow(Exception::class, 'masih dibuka')
        ->and(fn () => $this->voting->open($closing))->toThrow(Exception::class, 'tidak memerlukan keputusan')
        ->and(fn () => $this->voting->open($first->fresh()))->toThrow(Exception::class, 'sudah dibuka');
});

it('menolak menutup voting tanpa suara dan voting tetap terbuka', function (): void {
    $meeting = ($this->inProgress)(2, 2);
    $item = $meeting->agendaItems()->where('order', 1)->first();

    $this->voting->open($item);

    expect(fn () => $this->voting->close($item->fresh()))->toThrow(Exception::class, 'Belum ada suara')
        ->and($item->fresh()->isVotingOpen())->toBeTrue();
});

it('membatalkan voting membuang semua suara dan boleh dibuka ulang', function (): void {
    $meeting = ($this->inProgress)(2, 2);
    $item = $meeting->agendaItems()->where('order', 1)->first();
    $attendee = $meeting->attendees()->first();

    $this->voting->open($item);
    $this->voting->castVote($item, $attendee, RatAgendaItem::CHOICE_FOR);
    $this->voting->cancel($item->fresh());

    expect($item->fresh())->voting_status->toBeNull()->ballots_for->toBe(0)
        ->and($item->voteReceipts()->count())->toBe(0);

    $this->voting->open($item->fresh());
    $this->voting->castVote($item, $attendee, RatAgendaItem::CHOICE_AGAINST);

    expect($item->fresh()->ballots_against)->toBe(1);
});

it('keputusan khusus memakai ambang dua pertiga dari yang hadir', function (): void {
    $meeting = ($this->inProgress)(3, 3);
    $item = $meeting->agendaItems()->where('order', 2)->first();
    [$a, $b, $c] = $meeting->attendees()->get()->all();

    $this->voting->open($item);
    $this->voting->castVote($item, $a, RatAgendaItem::CHOICE_FOR);
    $this->voting->castVote($item, $b, RatAgendaItem::CHOICE_FOR);
    $this->voting->castVote($item, $c, RatAgendaItem::CHOICE_AGAINST);

    expect($this->voting->close($item->fresh())->result)->toBe(RatAgendaItem::RESULT_APPROVED);
});

it('mengunci pencatatan keputusan manual dan pembatalan hadir selama voting dibuka', function (): void {
    $meeting = ($this->inProgress)(2, 2);
    $item = $meeting->agendaItems()->where('order', 1)->first();
    $attendee = $meeting->attendees()->first();

    $this->voting->open($item);
    $this->voting->castVote($item, $attendee, RatAgendaItem::CHOICE_FOR);

    expect(fn () => app(RatAgendaService::class)->recordDecision($item->fresh(), ['method' => 'musyawarah', 'result' => 'approved']))
        ->toThrow(Exception::class, 'Voting elektronik sedang dibuka')
        ->and(fn () => app(RatAttendanceService::class)->undoCheckIn($attendee))->toThrow(Exception::class, 'sudah memberikan suara');
});

it('voting hanya dapat dibuka saat rapat berlangsung', function (): void {
    $meeting = RatMeeting::create([
        'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'luar_biasa',
        'mode' => 'hibrida', 'title' => 'Draf', 'scheduled_at' => '2027-03-15 09:00:00',
    ]);
    $item = $meeting->agendaItems()->create(['order' => 1, 'title' => 'Pinjaman', 'requires_decision' => true]);

    expect(fn () => $this->voting->open($item))->toThrow(Exception::class, 'saat rapat berlangsung');
});
