<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use App\Services\MemberUserAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function createCooperativeForMemberAccount(): Cooperative
{
    return Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000888',
        'name' => 'Koperasi Akun Anggota',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);
}

it('memperbarui email dan nama akun anggota yang sudah ada', function (): void {
    $cooperative = createCooperativeForMemberAccount();
    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'email' => 'lama@kdkmp.co.id',
        'name' => 'Nama Lama',
        'email_verified_at' => now(),
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $user->id,
        'nik' => '3201234567890101',
        'full_name' => 'Budi Santoso',
        'gender' => 'male',
        'phone' => '081234567801',
        'membership_status' => 'active',
    ]);

    app(MemberUserAccountService::class)->sync($member, [
        'name' => 'Budi Santoso Baru',
        'email' => 'baru@kdkmp.co.id',
        'password' => null,
    ]);

    $user->refresh();

    expect($user->name)->toBe('Budi Santoso Baru')
        ->and($user->email)->toBe('baru@kdkmp.co.id')
        ->and($user->email_verified_at)->toBeNull();
});

it('memperbarui kata sandi akun anggota yang sudah ada', function (): void {
    $cooperative = createCooperativeForMemberAccount();
    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'password' => Hash::make('password-lama'),
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $user->id,
        'nik' => '3201234567890102',
        'full_name' => 'Siti Nurhaliza',
        'gender' => 'female',
        'phone' => '081234567802',
        'membership_status' => 'active',
    ]);

    app(MemberUserAccountService::class)->sync($member, [
        'name' => $user->name,
        'email' => $user->email,
        'password' => 'password-baru-123',
    ]);

    $user->refresh();

    expect(Hash::check('password-baru-123', $user->password))->toBeTrue()
        ->and(Hash::check('password-lama', $user->password))->toBeFalse();
});

it('membuat akun login baru untuk anggota tanpa user', function (): void {
    $cooperative = createCooperativeForMemberAccount();

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => null,
        'nik' => '3201234567890103',
        'full_name' => 'Ahmad Rizki',
        'gender' => 'male',
        'phone' => '081234567803',
        'membership_status' => 'pending',
    ]);

    app(MemberUserAccountService::class)->sync($member, [
        'name' => 'Ahmad Rizki',
        'email' => 'ahmad.rizki@kdkmp.co.id',
        'password' => 'rahasia-baru-99',
    ]);

    $member->refresh();

    expect($member->user_id)->not->toBeNull()
        ->and($member->user?->email)->toBe('ahmad.rizki@kdkmp.co.id')
        ->and(Hash::check('rahasia-baru-99', $member->user->password))->toBeTrue();
});

it('mengabaikan sinkronisasi jika anggota belum punya user dan data akun kosong', function (): void {
    $cooperative = createCooperativeForMemberAccount();

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => null,
        'nik' => '3201234567890104',
        'full_name' => 'Tanpa Akun',
        'gender' => 'male',
        'phone' => '081234567804',
        'membership_status' => 'pending',
    ]);

    app(MemberUserAccountService::class)->sync($member, [
        'name' => '',
        'email' => '',
        'password' => null,
    ]);

    expect($member->fresh()->user_id)->toBeNull();
});
