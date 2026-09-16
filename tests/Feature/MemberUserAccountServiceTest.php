<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use App\Services\MemberUserAccountService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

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
        ->and($member->user?->affiliation)->toBe(Affiliation::Cooperative)
        ->and($member->user?->status)->toBe(User::STATUS_APPROVED)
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

it('menautkan anggota ke pengelola koperasi yang sama tanpa kata sandi', function (): void {
    $cooperative = createCooperativeForMemberAccount();
    $manager = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'email' => 'ketua@kdkmp.co.id',
        'name' => 'Ketua Koperasi',
        'affiliation' => Affiliation::Cooperative,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => null,
        'nik' => '3201234567890105',
        'full_name' => 'Ketua Koperasi',
        'gender' => 'male',
        'phone' => '081234567805',
        'membership_status' => 'pending',
    ]);

    app(MemberUserAccountService::class)->sync($member, [
        'link_user_id' => $manager->id,
    ]);

    expect($member->fresh()->user_id)->toBe($manager->id);
});

it('menautkan anggota ke pengelola yang emailnya sama tanpa kata sandi', function (): void {
    $cooperative = createCooperativeForMemberAccount();
    $manager = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'email' => 'bendahara@kdkmp.co.id',
        'affiliation' => Affiliation::Cooperative,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => null,
        'nik' => '3201234567890106',
        'full_name' => 'Bendahara',
        'gender' => 'female',
        'phone' => '081234567806',
        'membership_status' => 'pending',
    ]);

    app(MemberUserAccountService::class)->sync($member, [
        'name' => 'Bendahara',
        'email' => 'bendahara@kdkmp.co.id',
        'password' => null,
    ]);

    expect($member->fresh()->user_id)->toBe($manager->id);
});

it('menolak menautkan akun pengelola koperasi lain', function (): void {
    $cooperative = createCooperativeForMemberAccount();
    $other = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000777',
        'name' => 'Koperasi Lain',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);
    $manager = User::factory()->create([
        'cooperative_id' => $other->id,
        'affiliation' => Affiliation::Cooperative,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => null,
        'nik' => '3201234567890107',
        'full_name' => 'Anggota',
        'gender' => 'male',
        'phone' => '081234567807',
        'membership_status' => 'pending',
    ]);

    expect(fn () => app(MemberUserAccountService::class)->sync($member, [
        'link_user_id' => $manager->id,
    ]))->toThrow(ValidationException::class);
});

it('menolak menautkan akun yang sudah tertaut ke anggota lain', function (): void {
    $cooperative = createCooperativeForMemberAccount();
    $manager = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'affiliation' => Affiliation::Cooperative,
    ]);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $manager->id,
        'nik' => '3201234567890108',
        'full_name' => 'Anggota Pertama',
        'gender' => 'male',
        'phone' => '081234567808',
        'membership_status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => null,
        'nik' => '3201234567890109',
        'full_name' => 'Anggota Kedua',
        'gender' => 'female',
        'phone' => '081234567809',
        'membership_status' => 'pending',
    ]);

    expect(fn () => app(MemberUserAccountService::class)->sync($member, [
        'link_user_id' => $manager->id,
    ]))->toThrow(ValidationException::class);
});

it('menolak menautkan akun dinas ke anggota', function (): void {
    $cooperative = createCooperativeForMemberAccount();
    $dinasUser = User::factory()->dinas()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => null,
        'nik' => '3201234567890110',
        'full_name' => 'Anggota Dinas',
        'gender' => 'male',
        'phone' => '081234567810',
        'membership_status' => 'pending',
    ]);

    expect(fn () => app(MemberUserAccountService::class)->sync($member, [
        'link_user_id' => $dinasUser->id,
    ]))->toThrow(ValidationException::class);
});

it('mewajibkan kata sandi saat membuat akun login baru', function (): void {
    $cooperative = createCooperativeForMemberAccount();

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => null,
        'nik' => '3201234567890111',
        'full_name' => 'Tanpa Sandi',
        'gender' => 'male',
        'phone' => '081234567811',
        'membership_status' => 'pending',
    ]);

    expect(fn () => app(MemberUserAccountService::class)->sync($member, [
        'name' => 'Tanpa Sandi',
        'email' => 'baru-unik@kdkmp.co.id',
        'password' => null,
    ]))->toThrow(ValidationException::class);
});

it('grantManagerAccess menautkan atau membuat akun pengelola', function (): void {
    $cooperative = createCooperativeForMemberAccount();
    $manager = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'affiliation' => Affiliation::Cooperative,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => null,
        'nik' => '3201234567890112',
        'full_name' => 'Pengurus Baru',
        'gender' => 'male',
        'phone' => '081234567812',
        'membership_status' => 'pending',
    ]);

    $user = app(MemberUserAccountService::class)->grantManagerAccess($member, [
        'link_user_id' => $manager->id,
    ]);

    expect($user->id)->toBe($manager->id)
        ->and($member->fresh()->user_id)->toBe($manager->id);
});
