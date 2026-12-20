<?php

use App\Enums\CooperativeType;
use App\Enums\RatMeetingMode;
use App\Enums\RatMeetingStatus;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\RatMeeting;
use App\Models\RatMeetingAttendee;
use App\Models\User;
use App\Services\RatAttendanceService;
use App\Services\RatMaterialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Uji Kehadiran', 'slug' => 'koperasi-uji-hadir-'.uniqid(), 'village_id' => null,
        'status' => 'active', 'type' => CooperativeType::Umum,
    ]);

    $this->member = fn (string $status = 'active'): Member => Member::create([
        'cooperative_id' => $this->cooperative->id, 'full_name' => 'Anggota '.uniqid(), 'member_number' => 'M-'.uniqid(),
        'membership_status' => $status, 'phone' => '0812'.random_int(10000000, 99999999),
    ]);

    // Rapat luar biasa tidak memerlukan syarat keuangan, sehingga bisa langsung diumumkan.
    $this->announced = function (array $attributes = []): RatMeeting {
        $meeting = RatMeeting::create([
            'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'luar_biasa',
            'mode' => 'tatap_muka', 'title' => 'RALB 2026', 'scheduled_at' => '2027-03-15 09:00:00', ...$attributes,
        ]);

        return app(RatMaterialService::class)->announce($meeting);
    };

    $this->service = app(RatAttendanceService::class);
});

it('mengundang anggota aktif saja saat rapat diumumkan', function (): void {
    $active = collect(range(1, 3))->map(fn () => ($this->member)());
    ($this->member)('resigned');
    ($this->member)('pending');

    $meeting = ($this->announced)();

    expect($meeting->attendees()->pluck('member_id')->sort()->values()->all())
        ->toBe($active->pluck('id')->sort()->values()->all())
        ->and($this->service->inviteEligibleMembers($meeting))->toBe(0);
});

it('menghitung kuorum lebih dari setengah anggota berhak', function (): void {
    foreach (range(1, 10) as $i) {
        ($this->member)();
    }

    $meeting = ($this->announced)();
    $attendees = $meeting->attendees()->get();

    foreach ($attendees->take(5) as $attendee) {
        $this->service->checkIn($attendee);
    }

    expect($this->service->quorum($meeting))->toMatchArray(['eligible' => 10, 'present' => 5, 'required' => 6, 'reached' => false]);

    $this->service->checkIn($attendees[5]);

    expect($this->service->quorum($meeting)['reached'])->toBeTrue();
});

it('menolak memulai rapat sebelum kuorum tercapai lalu memulainya setelah tercapai', function (): void {
    foreach (range(1, 3) as $i) {
        ($this->member)();
    }

    $meeting = ($this->announced)();

    expect(fn () => $this->service->start($meeting))->toThrow(Exception::class, 'Kuorum belum tercapai');

    $meeting->attendees()->take(2)->get()->each(fn ($attendee) => $this->service->checkIn($attendee));

    expect($this->service->start($meeting->fresh(), User::factory()->create()->id)->status)->toBe(RatMeetingStatus::InProgress);
});

it('menunda rapat, mencatat kehadiran sesi pertama, dan memakai kuorum rapat lanjutan', function (): void {
    foreach (range(1, 10) as $i) {
        ($this->member)();
    }

    $meeting = ($this->announced)();
    $this->service->checkIn($meeting->attendees()->first());

    $adjourned = $this->service->adjourn($meeting, Carbon::parse('2027-03-22 09:00:00'), 'Kuorum tidak tercapai.');

    expect($adjourned->session_number)->toBe(2)
        ->and($adjourned->first_session_present_count)->toBe(1)
        ->and($adjourned->first_session_scheduled_at->toDateTimeString())->toBe('2027-03-15 09:00:00')
        ->and($adjourned->scheduled_at->toDateTimeString())->toBe('2027-03-22 09:00:00')
        ->and($adjourned->attendees()->where('status', RatMeetingAttendee::STATUS_PRESENT)->count())->toBe(0);

    // Rapat lanjutan tanpa batas minimum: satu anggota hadir sudah cukup.
    $this->service->checkIn($adjourned->attendees()->first());

    expect($this->service->quorum($adjourned->fresh()))->toMatchArray(['required' => 1, 'reached' => true]);
});

it('memakai ambang rapat lanjutan bila diisi', function (): void {
    foreach (range(1, 9) as $i) {
        ($this->member)();
    }

    $meeting = ($this->announced)(['adjourned_quorum_percentage' => 33.33]);
    $adjourned = $this->service->adjourn($meeting, Carbon::parse('2027-03-22 09:00:00'), 'Kuorum tidak tercapai.');

    expect($this->service->quorum($adjourned)['required'])->toBe(3);
});

it('menolak menunda rapat yang kuorumnya sudah tercapai', function (): void {
    ($this->member)();
    $meeting = ($this->announced)();
    $this->service->checkIn($meeting->attendees()->first());

    expect(fn () => $this->service->adjourn($meeting, Carbon::parse('2027-03-22 09:00:00'), 'x'))
        ->toThrow(Exception::class, 'Kuorum sudah tercapai');
});

it('mencatat cara hadir sesuai pelaksanaan rapat', function (): void {
    ($this->member)();
    ($this->member)();

    $online = ($this->announced)(['mode' => 'daring']);
    $attendee = $online->attendees()->first();

    expect($this->service->checkIn($attendee)->attendance_mode)->toBe(RatMeetingMode::Online)
        ->and(fn () => $this->service->checkIn($online->attendees()->skip(1)->first(), RatMeetingMode::InPerson))
        ->toThrow(Exception::class, 'tidak dapat dicatat');
});

it('menghitung kehadiran daring dan tatap muka pada rapat hibrida', function (): void {
    ($this->member)();
    ($this->member)();

    $meeting = ($this->announced)(['mode' => 'hibrida']);
    [$first, $second] = $meeting->attendees()->get()->all();

    $this->service->checkIn($first, RatMeetingMode::Online);
    $this->service->checkIn($second, RatMeetingMode::InPerson);

    expect($this->service->quorum($meeting))->toMatchArray(['present' => 2, 'online' => 1, 'in_person' => 1]);
});

it('menolak mencatat kehadiran pada rapat draf atau dibatalkan', function (): void {
    ($this->member)();
    $meeting = ($this->announced)();
    app(RatMaterialService::class)->cancel($meeting, 'Batal');

    expect(fn () => $this->service->checkIn($meeting->attendees()->first()))
        ->toThrow(Exception::class, 'Kehadiran tidak dapat dicatat');
});

it('mengunci aturan kuorum setelah rapat diumumkan', function (): void {
    $meeting = ($this->announced)();

    expect(fn () => $meeting->update(['quorum_percentage' => 30]))->toThrow(LogicException::class);
});
