<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Members\Pages\EditMember;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'slug' => 'koperasi-nomor-'.uniqid(),
        'name' => 'Koperasi Nomor',
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'phone' => '6281234500000',
    ]);
    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Satu Nomor',
        'nik' => '3201234567890123',
        'gender' => 'male',
        'address' => 'Jl. Uji',
        'phone' => '089900000000',
        'join_date' => '2025-01-01',
        'membership_status' => 'active',
    ]);
});

it('memakai nomor akun untuk anggota yang punya akun', function (): void {
    expect($this->member->fresh()->phone)->toBe('6281234500000');

    $this->member->update(['phone' => '089911112222']);
    expect($this->member->fresh()->phone)->toBe('6281234500000');

    $this->user->update(['phone' => '6281399998888']);
    expect($this->member->fresh()->phone)->toBe('6281399998888');
});

it('membiarkan nomor anggota tanpa akun', function (): void {
    $member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Tanpa Akun',
        'phone' => '089900000001',
        'membership_status' => 'active',
    ]);

    expect($member->fresh()->phone)->toBe('089900000001');
});

it('menolak nomor lain lewat ubah profil, tetapi menerima nomor yang sama', function (): void {
    $this->actingAs($this->user)->putJson('/api/auth/profile', ['phone' => '089911112222'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.phone_locked');

    $this->actingAs($this->user)->putJson('/api/auth/profile', ['phone' => '081234500000', 'address' => 'Alamat baru'])
        ->assertSuccessful();

    expect($this->member->fresh())->address->toBe('Alamat baru')->phone->toBe('6281234500000');
});

it('menolak nomor lain pada pengajuan anggota', function (): void {
    $this->member->update(['membership_status' => 'inactive']);

    $this->actingAs($this->user)->postJson('/api/auth/verify-member', ['phone' => '089911112222'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone');
});

it('mengganti nomor login saat pengurus mengubah nomor di panel', function (): void {
    Gate::before(fn () => true);
    $this->actingAs(User::factory()->create(['cooperative_id' => null]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative);
    $this->user->forceFill(['phone_verified_at' => now()])->save();
    User::factory()->create(['phone' => '6281200001111']);

    $edit = fn () => Livewire::test(EditMember::class, ['record' => $this->member->id])
        ->assertFormSet(['phone' => $this->user->fresh()->phone]);

    $edit()->fillForm(['phone' => '081200001111'])->call('save')->assertHasFormErrors(['phone']);
    $edit()->fillForm(['phone' => 'abc'])->call('save')->assertHasFormErrors(['phone']);
    $edit()->fillForm(['phone' => '0813-9999-8888'])->call('save')->assertHasNoFormErrors();

    expect($this->user->fresh())->phone->toBe('6281399998888')->phone_verified_at->toBeNull()
        ->and($this->member->fresh()->phone)->toBe('6281399998888');
});

it('menyamakan data lama hanya bila diminta', function (): void {
    DB::table('members')->where('id', $this->member->id)->update(['phone' => '089900000000']);

    $this->artisan('members:sync-phones')->assertSuccessful();
    expect($this->member->fresh()->phone)->toBe('089900000000');

    $this->artisan('members:sync-phones', ['--apply' => true])->assertSuccessful();
    expect($this->member->fresh()->phone)->toBe('6281234500000');
});
