<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('mengembalikan cooperative null saat koperasi anggota sudah di-soft-delete', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-status-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'legal_number' => 'BH-'.uniqid(),
        'name' => 'Koperasi Status',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
        'address' => 'Alamat',
    ]);

    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $user->id,
        'member_number' => 'M-'.uniqid(),
        'nik' => (string) random_int(1000000000000000, 9999999999999999),
        'full_name' => 'Anggota Uji',
        'gender' => 'male',
        'phone' => '081234567890',
        'membership_status' => 'active',
    ]);

    $cooperative->delete();

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/auth/member-verification-status')
        ->assertOk()
        ->assertJsonPath('data.member.cooperative', null);
});
