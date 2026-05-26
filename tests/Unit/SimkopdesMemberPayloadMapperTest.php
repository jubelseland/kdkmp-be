<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use App\Services\Simkopdes\SimkopdesMemberPayloadMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('maps member to simkopdes initial activation row', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '12345678901',
        'name' => 'Koperasi Test',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $user = User::factory()->create(['email' => 'suryadi@example.com']);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $user->id,
        'member_number' => 'M-2026-001',
        'nik' => '1611050102890001',
        'full_name' => 'SURYADI',
        'gender' => 'male',
        'address' => 'Alamat test',
        'phone' => '6281234567890',
        'membership_status' => 'active',
    ]);

    $mapper = new SimkopdesMemberPayloadMapper;

    expect($mapper->member($member))->toBe([
        'nama' => 'SURYADI',
        'jenis_kelamin' => 'LAKI-LAKI',
        'jabatan' => 'ANGGOTA',
        'posisi' => 'ANGGOTA',
        'niak' => 'M-2026-001',
        'nik' => '1611050102890001',
        'phone' => '6281234567890',
        'email' => 'suryadi@example.com',
    ]);

    expect($mapper->initialActivation($cooperative, collect([$member])))->toBe([
        'nikop' => '12345678901',
        'anggota' => [
            [
                'nama' => 'SURYADI',
                'jenis_kelamin' => 'LAKI-LAKI',
                'jabatan' => 'ANGGOTA',
                'posisi' => 'ANGGOTA',
                'niak' => 'M-2026-001',
                'nik' => '1611050102890001',
                'phone' => '6281234567890',
                'email' => 'suryadi@example.com',
            ],
        ],
    ]);
});

it('skips members without nik in bulk payload', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '99988877766',
        'name' => 'Koperasi Tanpa NIK Anggota',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'member_number' => 'M-002',
        'nik' => null,
        'full_name' => 'Tanpa NIK',
        'gender' => 'female',
        'address' => 'Alamat',
        'phone' => '081',
        'membership_status' => 'active',
    ]);

    $payload = (new SimkopdesMemberPayloadMapper)->initialActivation($cooperative, collect([$member]));

    expect($payload['anggota'])->toBe([]);
});

it('maps female gender to PEREMPUAN', function (): void {
    $member = Member::make([
        'full_name' => 'SUTIAR AS',
        'gender' => 'female',
        'nik' => '1611050102890002',
    ]);

    $row = (new SimkopdesMemberPayloadMapper)->member($member);

    expect($row['jenis_kelamin'])->toBe('PEREMPUAN');
});
