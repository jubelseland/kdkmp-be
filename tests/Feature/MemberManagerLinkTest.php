<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use App\Services\MemberAdminCreateService;
use Illuminate\Database\QueryException;

function createCooperativeForManagerLink(): Cooperative
{
    return Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000666',
        'name' => 'Koperasi Tautan Pengelola',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);
}

it('createOrRestore menautkan anggota ke pengelola yang sudah ada', function (): void {
    $cooperative = createCooperativeForManagerLink();
    $manager = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'email' => 'pengurus@kdkmp.co.id',
        'affiliation' => Affiliation::Cooperative,
    ]);

    $result = app(MemberAdminCreateService::class)->createOrRestore([
        'nik' => '3120990009898111',
        'full_name' => 'Pengurus Koperasi',
        'phone' => '081234567890',
        'gender' => 'male',
        'address' => 'Jl. Tes',
        'join_date' => '2026-08-01',
        'user' => [
            'link_user_id' => $manager->id,
        ],
    ], $cooperative->id);

    expect($result->member->user_id)->toBe($manager->id)
        ->and($result->restored)->toBeFalse();
});

it('createOrRestore menautkan lewat email pengelola tanpa kata sandi', function (): void {
    $cooperative = createCooperativeForManagerLink();
    $manager = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'email' => 'kasir@kdkmp.co.id',
        'affiliation' => Affiliation::Cooperative,
    ]);

    $result = app(MemberAdminCreateService::class)->createOrRestore([
        'nik' => '3120990009898222',
        'full_name' => 'Kasir Koperasi',
        'phone' => '081234567891',
        'gender' => 'female',
        'address' => 'Jl. Kasir',
        'join_date' => '2026-08-01',
        'user' => [
            'name' => 'Kasir Koperasi',
            'email' => 'kasir@kdkmp.co.id',
        ],
    ], $cooperative->id);

    expect($result->member->user_id)->toBe($manager->id);
});

it('menolak dua anggota memakai user_id yang sama', function (): void {
    $cooperative = createCooperativeForManagerLink();
    $manager = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'affiliation' => Affiliation::Cooperative,
    ]);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $manager->id,
        'nik' => '3201234567890201',
        'full_name' => 'Anggota Satu',
        'gender' => 'male',
        'phone' => '081234567821',
        'membership_status' => 'active',
    ]);

    expect(fn () => Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $manager->id,
        'nik' => '3201234567890202',
        'full_name' => 'Anggota Dua',
        'gender' => 'female',
        'phone' => '081234567822',
        'membership_status' => 'pending',
    ]))->toThrow(QueryException::class);
});
