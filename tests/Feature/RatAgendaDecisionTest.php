<?php

use App\Enums\CooperativeType;
use App\Enums\RatMeetingStatus;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\RatAgendaItem;
use App\Models\RatMeeting;
use App\Services\RatAgendaService;
use App\Services\RatAttendanceService;
use App\Services\RatMaterialService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Uji Keputusan', 'slug' => 'koperasi-uji-keputusan-'.uniqid(), 'village_id' => null,
        'status' => 'active', 'type' => CooperativeType::Umum,
    ]);

    $this->agenda = app(RatAgendaService::class);

    // Rapat luar biasa berlangsung dengan $present dari $members anggota hadir, dan satu mata acara.
    $this->inProgress = function (int $members, int $present, array $item = []): RatAgendaItem {
        foreach (range(1, $members) as $i) {
            Member::create([
                'cooperative_id' => $this->cooperative->id, 'full_name' => "Anggota {$i}", 'member_number' => sprintf('M-%03d', $i),
                'membership_status' => 'active', 'phone' => '0812'.random_int(10000000, 99999999),
            ]);
        }

        $meeting = RatMeeting::create([
            'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'luar_biasa',
            'mode' => 'tatap_muka', 'title' => 'RALB', 'scheduled_at' => '2027-03-15 09:00:00',
        ]);

        $agendaItem = $meeting->agendaItems()->create([
            'order' => 1, 'title' => 'Perubahan AD/ART', 'requires_decision' => true, ...$item,
        ]);

        $meeting = app(RatMaterialService::class)->announce($meeting);
        $attendance = app(RatAttendanceService::class);
        $meeting->attendees()->take($present)->get()->each(fn ($attendee) => $attendance->checkIn($attendee));
        $attendance->start($meeting->fresh());

        return $agendaItem->fresh();
    };
});

it('mengisi mata acara bawaan RAT tahunan sekali saja', function (): void {
    $meeting = RatMeeting::create([
        'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'tahunan',
        'mode' => 'tatap_muka', 'title' => 'RAT 2026', 'scheduled_at' => '2027-03-15 09:00:00',
    ]);

    expect($this->agenda->createDefaultAgenda($meeting))->toBe(9)
        ->and($this->agenda->createDefaultAgenda($meeting))->toBe(0)
        ->and($meeting->agendaItems()->where('code', RatAgendaItem::CODE_SHU)->value('requires_decision'))->toBeTrue()
        ->and($meeting->agendaItems()->pluck('order')->all())->toBe(range(1, 9));
});

it('mencatat keputusan musyawarah mufakat', function (): void {
    $item = ($this->inProgress)(3, 2);

    $decided = $this->agenda->recordDecision($item, ['method' => 'musyawarah', 'result' => 'approved', 'minutes' => 'Disepakati bulat.']);

    expect($decided)
        ->result->toBe(RatAgendaItem::RESULT_APPROVED)
        ->present_count->toBe(2)
        ->votes_for->toBeNull()
        ->minutes->toBe('Disepakati bulat.');
});

it('pemungutan suara biasa disetujui bila setuju lebih banyak dari tidak setuju', function (int $for, int $against, int $abstain, string $result): void {
    $item = ($this->inProgress)(10, 10);

    $decided = $this->agenda->recordDecision($item, ['method' => 'voting', 'votes_for' => $for, 'votes_against' => $against, 'votes_abstain' => $abstain]);

    expect($decided->result)->toBe($result);
})->with([
    'lebih banyak setuju' => [4, 3, 3, 'approved'],
    'seri' => [4, 4, 2, 'rejected'],
    'lebih banyak tidak setuju' => [3, 5, 2, 'rejected'],
]);

it('keputusan khusus memerlukan dua pertiga dari anggota yang hadir', function (int $for, string $result): void {
    $item = ($this->inProgress)(9, 9, ['is_special_decision' => true, 'special_threshold_percentage' => 66.67]);

    expect($this->agenda->requiredSpecialVotes($item, 9))->toBe(6);

    $decided = $this->agenda->recordDecision($item, ['method' => 'voting', 'votes_for' => $for, 'votes_against' => 9 - $for, 'votes_abstain' => 0]);

    expect($decided->result)->toBe($result);
})->with([
    'enam dari sembilan' => [6, 'approved'],
    'lima dari sembilan' => [5, 'rejected'],
]);

it('dua dari tiga hadir memenuhi ambang dua pertiga', function (): void {
    $item = ($this->inProgress)(3, 3, ['is_special_decision' => true, 'special_threshold_percentage' => 66.67]);

    expect($this->agenda->requiredSpecialVotes($item, 3))->toBe(2);
});

it('menolak jumlah suara melebihi anggota yang hadir', function (): void {
    $item = ($this->inProgress)(5, 3);

    expect(fn () => $this->agenda->recordDecision($item, ['method' => 'voting', 'votes_for' => 3, 'votes_against' => 1, 'votes_abstain' => 0]))
        ->toThrow(Exception::class, 'melebihi anggota yang hadir');
});

it('menolak mencatat keputusan sebelum rapat dimulai', function (): void {
    $meeting = RatMeeting::create([
        'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'luar_biasa',
        'mode' => 'tatap_muka', 'title' => 'RALB', 'scheduled_at' => '2027-03-15 09:00:00',
    ]);
    $item = $meeting->agendaItems()->create(['order' => 1, 'title' => 'Uji', 'requires_decision' => true]);

    expect(fn () => $this->agenda->recordDecision($item, ['method' => 'musyawarah', 'result' => 'approved']))
        ->toThrow(Exception::class, 'saat rapat berlangsung');
});

it('mengunci susunan mata acara setelah rapat diumumkan tetapi tetap menerima keputusan', function (): void {
    $item = ($this->inProgress)(2, 2);

    expect(fn () => $item->update(['title' => 'Diubah']))->toThrow(LogicException::class)
        ->and(fn () => $item->meeting->agendaItems()->create(['order' => 9, 'title' => 'Baru']))->toThrow(LogicException::class)
        ->and(fn () => $item->fresh()->delete())->toThrow(LogicException::class);

    expect($this->agenda->recordDecision($item->fresh(), ['method' => 'musyawarah', 'result' => 'rejected'])->result)
        ->toBe(RatAgendaItem::RESULT_REJECTED);
});

it('mendaftar mata acara yang belum diputuskan', function (): void {
    $item = ($this->inProgress)(2, 2);
    $meeting = $item->meeting;

    expect($this->agenda->pendingDecisions($meeting))->toHaveCount(1);

    $this->agenda->recordDecision($item, ['method' => 'musyawarah', 'result' => 'approved']);

    expect($this->agenda->pendingDecisions($meeting))->toHaveCount(0)
        ->and($meeting->fresh()->status)->toBe(RatMeetingStatus::InProgress);
});
