<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\MemberResignations\Pages\CreateMemberResignation;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberResignation;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Gate::before(fn (): bool => true);
});

it('membuat pengunduran diri dengan cooperative_id dari tenant sebelum generate nomor', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-resign-'.$suffix,
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Resign',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890123',
        'full_name' => 'Anggota Resign',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '081234567890',
        'membership_status' => 'active',
    ]);

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    $this->actingAs($user);

    Livewire::test(CreateMemberResignation::class)
        ->fillForm([
            'member_id' => $member->id,
            'reason' => 'Pindah domisili ke luar daerah untuk bekerja',
            'request_date' => '2026-08-07',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified()
        ->assertRedirect();

    $resignation = MemberResignation::query()
        ->where('member_id', $member->id)
        ->first();

    expect($resignation)->not->toBeNull()
        ->and($resignation->cooperative_id)->toBe($cooperative->id)
        ->and($resignation->resignation_number)->not->toBeEmpty()
        ->and($resignation->resignation_number)->toStartWith('RES')
        ->and($resignation->status)->toBe('pending');
});
