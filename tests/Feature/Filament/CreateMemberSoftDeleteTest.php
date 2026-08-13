<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Members\Pages\CreateMember;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Gate::before(fn (): bool => true);
});

it('merestore member soft-deleted saat create ulang NIK tanpa cooperative_id di form', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-member-soft-'.$suffix,
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Member Soft',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $deleted = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3120990009898994',
        'full_name' => 'Anggota Lama',
        'gender' => 'male',
        'address' => 'Alamat lama',
        'phone' => '081111111111',
        'membership_status' => 'inactive',
    ]);
    $deleted->delete();

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    $this->actingAs($user);

    Livewire::test(CreateMember::class)
        ->fillForm([
            'nik' => '3120990009898994',
            'full_name' => 'Hahaha',
            'phone' => '081234567890',
            'gender' => 'male',
            'address' => 'Jl. Tes',
            'join_date' => '2026-08-01',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified()
        ->assertRedirect();

    $restored = Member::query()
        ->where('cooperative_id', $cooperative->id)
        ->where('nik', '3120990009898994')
        ->first();

    expect($restored)->not->toBeNull()
        ->and($restored->id)->toBe($deleted->id)
        ->and($restored->deleted_at)->toBeNull()
        ->and($restored->full_name)->toBe('Hahaha')
        ->and($restored->membership_status)->toBe('pending');

    expect(
        Member::withTrashed()
            ->where('cooperative_id', $cooperative->id)
            ->where('nik', '3120990009898994')
            ->count()
    )->toBe(1);
});
