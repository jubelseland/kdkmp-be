<?php

use App\Enums\CooperativeType;
use App\Enums\RatMeetingStatus;
use App\Filament\Resources\RatMeetings\Pages\CreateRatMeeting;
use App\Filament\Resources\RatMeetings\Pages\EditRatMeeting;
use App\Filament\Resources\RatMeetings\Pages\ListRatMeetings;
use App\Filament\Resources\RatMeetings\RatMeetingResource;
use App\Filament\Resources\RatMeetings\RelationManagers\AgendaItemsRelationManager;
use App\Filament\Resources\RatMeetings\RelationManagers\AttendeesRelationManager;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\RatMeeting;
use App\Models\User;
use App\Services\RatAttendanceService;
use App\Services\RatMaterialService;
use App\Services\RatVotingService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Gate::before(fn (): bool => true);

    $this->cooperative = Cooperative::create([
        'village_id' => null, 'slug' => 'koperasi-rat-'.uniqid(), 'name' => 'Koperasi RAT',
        'type' => CooperativeType::KDKMP->value, 'status' => 'active',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
});

it('membuat rapat anggota berstatus draf untuk koperasi aktif', function (): void {
    Livewire::test(CreateRatMeeting::class)
        ->fillForm([
            'meeting_type' => 'tahunan',
            'fiscal_year' => 2026,
            'mode' => 'tatap_muka',
            'title' => 'RAT Tahun Buku 2026',
            'scheduled_at' => '2027-03-15 09:00',
            'location' => 'Balai Desa',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    $meeting = RatMeeting::sole();

    expect($meeting->cooperative_id)->toBe($this->cooperative->id)
        ->and($meeting->status)->toBe(RatMeetingStatus::Draft);
});

it('menampilkan kesiapan dan menolak pengumuman bila syarat belum terpenuhi', function (): void {
    $meeting = RatMeeting::create([
        'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'tahunan',
        'mode' => 'tatap_muka', 'title' => 'RAT Tahun Buku 2026', 'scheduled_at' => '2027-03-15 09:00:00', 'status' => 'draft',
    ]);

    Livewire::test(EditRatMeeting::class, ['record' => $meeting->getRouteKey()])
        ->assertSee('Kesiapan dan Bahan')
        ->assertSee('Jurnal penutup tahun buku sudah diposting')
        ->callAction('announce')
        ->assertNotified('Rapat belum dapat diumumkan');

    expect($meeting->fresh()->status)->toBe(RatMeetingStatus::Draft);
});

it('membatalkan rapat lewat aksi', function (): void {
    $meeting = RatMeeting::create([
        'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'luar_biasa',
        'mode' => 'daring', 'title' => 'RALB', 'scheduled_at' => '2027-03-15 09:00:00', 'status' => 'draft',
    ]);

    Livewire::test(EditRatMeeting::class, ['record' => $meeting->getRouteKey()])
        ->callAction('cancel', ['reason' => 'Ditunda'])
        ->assertHasNoActionErrors();

    expect($meeting->fresh()->status)->toBe(RatMeetingStatus::Cancelled);
});

it('hanya menampilkan rapat milik koperasi aktif', function (): void {
    $other = Cooperative::create([
        'village_id' => null, 'slug' => 'koperasi-lain-'.uniqid(), 'name' => 'Koperasi Lain',
        'type' => CooperativeType::KDKMP->value, 'status' => 'active',
    ]);

    $own = RatMeeting::create([
        'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'tahunan',
        'mode' => 'tatap_muka', 'title' => 'RAT Sendiri', 'scheduled_at' => '2027-03-15 09:00:00', 'status' => 'draft',
    ]);
    $foreign = RatMeeting::create([
        'cooperative_id' => $other->id, 'fiscal_year' => 2026, 'meeting_type' => 'tahunan',
        'mode' => 'tatap_muka', 'title' => 'RAT Lain', 'scheduled_at' => '2027-03-15 09:00:00', 'status' => 'draft',
    ]);

    // Daftarkan scope tenant seperti middleware panel pada request sungguhan.
    RatMeetingResource::registerTenancyModelGlobalScope(Filament::getPanel('koperasi'));

    Livewire::test(ListRatMeetings::class)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$foreign]);
});

it('menyimpan aturan kuorum dari langkah wizard', function (): void {
    Livewire::test(CreateRatMeeting::class)
        ->fillForm([
            'meeting_type' => 'tahunan', 'fiscal_year' => 2026, 'mode' => 'hibrida',
            'title' => 'RAT Tahun Buku 2026', 'scheduled_at' => '2027-03-15 09:00',
            'location' => 'Balai Desa', 'online_url' => 'https://meet.example.test/rat',
            'quorum_percentage' => 60, 'adjourned_quorum_percentage' => 30,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(RatMeeting::sole())
        ->quorum_percentage->toEqual(60)
        ->adjourned_quorum_percentage->toEqual(30);
});

it('mencatat kehadiran dari tabel daftar hadir lalu memulai rapat', function (): void {
    foreach (range(1, 3) as $i) {
        Member::create([
            'cooperative_id' => $this->cooperative->id, 'full_name' => "Anggota {$i}", 'member_number' => "M-00{$i}",
            'membership_status' => 'active', 'phone' => '0812'.random_int(10000000, 99999999),
        ]);
    }

    $meeting = app(RatMaterialService::class)->announce(RatMeeting::create([
        'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'luar_biasa',
        'mode' => 'tatap_muka', 'title' => 'RALB', 'scheduled_at' => '2027-03-15 09:00:00',
    ]));

    $attendees = $meeting->attendees()->orderBy('member_number')->get();

    Livewire::test(AttendeesRelationManager::class, ['ownerRecord' => $meeting, 'pageClass' => EditRatMeeting::class])
        ->assertCanSeeTableRecords($attendees)
        ->assertSee('Hadir 0 dari 3 anggota berhak')
        ->callTableAction('checkIn', $attendees[0])
        ->callTableBulkAction('bulkCheckIn', [$attendees[1]])
        ->assertSee('Kuorum tercapai.');

    Livewire::test(EditRatMeeting::class, ['record' => $meeting->getRouteKey()])
        ->assertActionHidden('adjourn')
        ->callAction('start');

    expect($meeting->fresh()->status)->toBe(RatMeetingStatus::InProgress);
});

it('menunda rapat yang kuorumnya tidak tercapai', function (): void {
    Member::create([
        'cooperative_id' => $this->cooperative->id, 'full_name' => 'Anggota', 'member_number' => 'M-001',
        'membership_status' => 'active', 'phone' => '0812'.random_int(10000000, 99999999),
    ]);

    $meeting = app(RatMaterialService::class)->announce(RatMeeting::create([
        'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'luar_biasa',
        'mode' => 'tatap_muka', 'title' => 'RALB', 'scheduled_at' => '2027-03-15 09:00:00',
    ]));

    Livewire::test(EditRatMeeting::class, ['record' => $meeting->getRouteKey()])
        ->callAction('adjourn', ['rescheduled_at' => '2027-03-22 09:00', 'reason' => 'Kuorum tidak tercapai.'])
        ->assertNotified('Rapat ditunda');

    expect($meeting->fresh())->session_number->toBe(2)->status->toBe(RatMeetingStatus::Announced);
});

it('mengisi mata acara bawaan saat RAT tahunan dibuat lalu dapat ditambah', function (): void {
    Livewire::test(CreateRatMeeting::class)
        ->fillForm([
            'meeting_type' => 'tahunan', 'fiscal_year' => 2026, 'mode' => 'tatap_muka',
            'title' => 'RAT Tahun Buku 2026', 'scheduled_at' => '2027-03-15 09:00', 'location' => 'Balai Desa',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $meeting = RatMeeting::sole();

    expect($meeting->agendaItems()->count())->toBe(9);

    Livewire::test(AgendaItemsRelationManager::class, ['ownerRecord' => $meeting, 'pageClass' => EditRatMeeting::class])
        ->assertSee('Penetapan pembagian SHU')
        ->callTableAction('create', data: ['title' => 'Perubahan AD/ART', 'requires_decision' => true, 'is_special_decision' => true, 'special_threshold_percentage' => 75])
        ->assertHasNoTableActionErrors();

    expect($meeting->agendaItems()->reorder()->latest('id')->first())
        ->order->toBe(10)
        ->is_special_decision->toBeTrue();
});

it('mencatat keputusan pemungutan suara dari tabel mata acara', function (): void {
    foreach (range(1, 3) as $i) {
        Member::create([
            'cooperative_id' => $this->cooperative->id, 'full_name' => "Anggota {$i}", 'member_number' => "M-00{$i}",
            'membership_status' => 'active', 'phone' => '0812'.random_int(10000000, 99999999),
        ]);
    }

    $meeting = RatMeeting::create([
        'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'luar_biasa',
        'mode' => 'tatap_muka', 'title' => 'RALB', 'scheduled_at' => '2027-03-15 09:00:00',
    ]);
    $item = $meeting->agendaItems()->create(['order' => 1, 'title' => 'Pinjaman bank', 'requires_decision' => true]);

    $meeting = app(RatMaterialService::class)->announce($meeting);
    $meeting->attendees()->get()->each(fn ($attendee) => app(RatAttendanceService::class)->checkIn($attendee));
    app(RatAttendanceService::class)->start($meeting->fresh());

    Livewire::test(AgendaItemsRelationManager::class, ['ownerRecord' => $meeting->fresh(), 'pageClass' => EditRatMeeting::class])
        ->assertSee('1 mata acara belum diputuskan.')
        ->assertTableActionHidden('edit', $item)
        ->callTableAction('decide', $item, ['method' => 'voting', 'votes_for' => 2, 'votes_against' => 1, 'votes_abstain' => 0, 'minutes' => 'Setuju pinjaman.'])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Mata acara Disetujui');

    expect($item->fresh())->result->toBe('approved')->votes_for->toBe(2);
});

it('mengesahkan rapat lewat aksi dan menampilkan tautan berita acara', function (): void {
    $meeting = RatMeeting::create([
        'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'luar_biasa',
        'mode' => 'tatap_muka', 'title' => 'RALB', 'scheduled_at' => '2027-03-15 09:00:00',
    ]);
    $meeting->agendaItems()->create(['order' => 1, 'title' => 'Pinjaman bank', 'requires_decision' => true]);
    RatMeeting::whereKey($meeting->id)->update(['status' => 'in_progress', 'started_at' => now()]);

    Livewire::test(EditRatMeeting::class, ['record' => $meeting->getRouteKey()])
        ->assertActionVisible('ratify')
        ->assertActionHidden('minutes')
        ->callAction('ratify', ['chairperson_name' => 'Budi', 'secretary_name' => 'Siti'])
        ->assertNotified('Rapat belum dapat disahkan');

    $meeting->agendaItems()->update(['result' => 'approved', 'decision_method' => 'musyawarah']);

    Livewire::test(EditRatMeeting::class, ['record' => $meeting->getRouteKey()])
        ->callAction('ratify', ['chairperson_name' => 'Budi', 'secretary_name' => 'Siti'])
        ->assertNotified('Rapat disahkan');

    expect($meeting->fresh()->status)->toBe(RatMeetingStatus::Ratified);

    Livewire::test(EditRatMeeting::class, ['record' => $meeting->getRouteKey()])
        ->assertActionVisible('minutes')
        ->assertActionHidden('ratify');
});

it('membuka, mengisi, dan menutup voting elektronik lewat aksi mata acara', function (): void {
    foreach ([1, 2] as $i) {
        Member::create([
            'cooperative_id' => $this->cooperative->id, 'full_name' => "Anggota {$i}", 'member_number' => "M-00{$i}",
            'membership_status' => 'active', 'phone' => '0812'.random_int(10000000, 99999999),
        ]);
    }

    $meeting = RatMeeting::create([
        'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'luar_biasa',
        'mode' => 'hibrida', 'title' => 'RALB', 'scheduled_at' => '2027-03-15 09:00:00',
    ]);
    $item = $meeting->agendaItems()->create(['order' => 1, 'title' => 'Pinjaman bank', 'requires_decision' => true]);

    $meeting = app(RatMaterialService::class)->announce($meeting);
    $meeting->attendees()->get()->each(fn ($attendee) => app(RatAttendanceService::class)->checkIn($attendee));
    app(RatAttendanceService::class)->start($meeting->fresh());

    $component = Livewire::test(AgendaItemsRelationManager::class, ['ownerRecord' => $meeting->fresh(), 'pageClass' => EditRatMeeting::class])
        ->assertTableActionVisible('openVoting', $item)
        ->assertTableActionHidden('closeVoting', $item)
        ->callTableAction('openVoting', $item)
        ->assertNotified('Voting dibuka')
        ->assertTableActionHidden('openVoting', $item)
        ->assertTableActionHidden('decide', $item)
        ->assertTableActionVisible('closeVoting', $item);

    $component->callTableAction('closeVoting', $item)->assertNotified('Aksi voting gagal');

    $meeting->attendees()->get()->each(fn ($attendee) => app(RatVotingService::class)->castVote($item, $attendee, 'for'));

    $component->callTableAction('closeVoting', $item)->assertNotified('Voting ditutup dan keputusan dicatat');

    expect($item->fresh())->result->toBe('approved')->votes_for->toBe(2);
});
