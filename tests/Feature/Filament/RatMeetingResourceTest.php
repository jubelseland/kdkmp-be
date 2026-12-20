<?php

use App\Enums\CooperativeType;
use App\Enums\RatMeetingStatus;
use App\Filament\Resources\RatMeetings\Pages\CreateRatMeeting;
use App\Filament\Resources\RatMeetings\Pages\EditRatMeeting;
use App\Filament\Resources\RatMeetings\Pages\ListRatMeetings;
use App\Filament\Resources\RatMeetings\RatMeetingResource;
use App\Models\Cooperative;
use App\Models\RatMeeting;
use App\Models\User;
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
        ->assertSee('Kesiapan RAT')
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
