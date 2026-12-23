<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Services\Simkopdes\SimkopdesCrypto;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'simkopdes.enabled' => true,
        'simkopdes.secret_key' => '1a2b3c4d5e6f7g8h9i0j1k2l3m4n5o6p',
        'simkopdes.secret_key_iv' => '1234567890abcdef',
        'simkopdes.source_identification_number' => 'KDKMP-TNG-TEST-SIN',
        'simkopdes.inbound_auth.token_cache_prefix' => 'test:simkopdes:inbound:'.uniqid(),
    ]);
});

it('issues token when source identification number is valid', function (): void {
    $response = $this->postJson('/api/technology-provider-member/auth', [
        'source_identification_number' => 'KDKMP-TNG-TEST-SIN',
    ]);

    $response->assertOk()
        ->assertJson([
            'message' => 'Success',
        ])
        ->assertJsonStructure(['token']);

    expect($response->json('token'))->toBeString()->not->toBeEmpty();
});

it('rejects auth when source identification number is invalid', function (): void {
    $this->postJson('/api/technology-provider-member/auth', [
        'source_identification_number' => 'WRONG',
    ])
        ->assertUnauthorized()
        ->assertJson(['message' => 'Unauthorized']);
});

it('syncs decrypted member payload from simkopdes', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '12345678901',
        'name' => 'Koperasi Inbound',
        'address' => 'Jl. Koperasi No. 1',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $crypto = SimkopdesCrypto::fromConfig();
    $plaintext = [
        'nama' => 'SURYADI',
        'jenis_kelamin' => 'LAKI-LAKI',
        'jabatan' => 'ANGGOTA',
        'posisi' => 'ANGGOTA',
        'niak' => null,
        'nik' => '1611050102890001',
        'phone' => '6281234567890',
        'email' => 'abc@gmail.com',
        'nikop' => '12345678901',
    ];
    $encrypted = $crypto->encryptJson($plaintext);

    $auth = $this->postJson('/api/technology-provider-member/auth', [
        'source_identification_number' => 'KDKMP-TNG-TEST-SIN',
    ]);

    $token = (string) $auth->json('token');

    $this->postJson('/api/technology-provider-member/sync-cooperative-member', [
        'data' => $encrypted,
    ], [
        'Authorization' => 'Bearer '.$token,
    ])
        ->assertOk()
        ->assertJson([
            'message' => 'Success',
            'data' => [],
        ]);

    $member = Member::query()
        ->where('cooperative_id', $cooperative->id)
        ->where('nik', '1611050102890001')
        ->first();

    expect($member)->not->toBeNull()
        ->and($member->full_name)->toBe('SURYADI')
        ->and($member->gender)->toBe('male')
        ->and($member->membership_status)->toBe('active')
        ->and($member->member_number)->toMatch('/^9\d{11}$/');
});

it('ignores simkopdes niak and uses local member number format on inbound create', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '12345678901',
        'name' => 'Koperasi Inbound NIAK',
        'address' => 'Jl. Koperasi No. 1',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $crypto = SimkopdesCrypto::fromConfig();
    $encrypted = $crypto->encryptJson([
        'nama' => 'John Doe',
        'jenis_kelamin' => 'LAKI-LAKI',
        'jabatan' => 'ANGGOTA',
        'posisi' => 'ANGGOTA',
        'niak' => '3212022212030022',
        'nik' => '3212022212030022',
        'phone' => '081234567890',
        'email' => null,
        'nikop' => '12345678901',
    ]);

    $token = (string) $this->postJson('/api/technology-provider-member/auth', [
        'source_identification_number' => 'KDKMP-TNG-TEST-SIN',
    ])->json('token');

    $this->postJson('/api/technology-provider-member/sync-cooperative-member', [
        'data' => $encrypted,
    ], [
        'Authorization' => 'Bearer '.$token,
    ])->assertOk();

    $member = Member::query()
        ->where('cooperative_id', $cooperative->id)
        ->where('nik', '3212022212030022')
        ->first();

    expect($member)->not->toBeNull()
        ->and($member->member_number)->not->toBe('3212022212030022')
        ->and($member->member_number)->toMatch('/^9\d{11}$/');
});

it('updates existing member on repeat sync', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '12345678901',
        'name' => 'Koperasi Update',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'member_number' => 'M-OLD',
        'nik' => '1611050102890001',
        'full_name' => 'Nama Lama',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '0800',
        'membership_status' => 'active',
    ]);

    $crypto = SimkopdesCrypto::fromConfig();
    $encrypted = $crypto->encryptJson([
        'nama' => 'SURYADI BARU',
        'jenis_kelamin' => 'LAKI-LAKI',
        'jabatan' => 'ANGGOTA',
        'posisi' => 'ANGGOTA',
        'niak' => '1611050102890001',
        'nik' => '1611050102890001',
        'phone' => '628999',
        'email' => null,
        'nikop' => '12345678901',
    ]);

    $token = (string) $this->postJson('/api/technology-provider-member/auth', [
        'source_identification_number' => 'KDKMP-TNG-TEST-SIN',
    ])->json('token');

    $this->postJson('/api/technology-provider-member/sync-cooperative-member', [
        'data' => $encrypted,
    ], [
        'Authorization' => 'Bearer '.$token,
    ])->assertOk();

    $member = Member::query()->where('nik', '1611050102890001')->first();

    expect($member?->full_name)->toBe('SURYADI BARU')
        ->and($member?->phone)->toBe('628999')
        ->and($member?->member_number)->toBe('M-OLD');
});

it('rejects sync without bearer token', function (): void {
    $this->postJson('/api/technology-provider-member/sync-cooperative-member', [
        'data' => 'invalid',
    ])->assertUnauthorized();
});

it('returns 422 when cooperative nikop is unknown', function (): void {
    $crypto = SimkopdesCrypto::fromConfig();
    $encrypted = $crypto->encryptJson([
        'nama' => 'SURYADI',
        'jenis_kelamin' => 'LAKI-LAKI',
        'jabatan' => 'ANGGOTA',
        'posisi' => 'ANGGOTA',
        'nik' => '1611050102890001',
        'nikop' => '99999999999',
    ]);

    $token = (string) $this->postJson('/api/technology-provider-member/auth', [
        'source_identification_number' => 'KDKMP-TNG-TEST-SIN',
    ])->json('token');

    $this->postJson('/api/technology-provider-member/sync-cooperative-member', [
        'data' => $encrypted,
    ], [
        'Authorization' => 'Bearer '.$token,
    ])->assertStatus(422);
});

it('keeps cooperative data of an existing member on inbound sync', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null, 'nik' => '12345678901', 'name' => 'Koperasi Data Lama',
        'address' => 'Jl. Koperasi No. 1', 'type' => CooperativeType::KDKMP->value, 'status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id, 'member_number' => 'M-OLD', 'nik' => '1611050102890001',
        'full_name' => 'Nama Lama', 'gender' => 'female', 'address' => 'Jl. Rumah Anggota 9',
        'phone' => '0800', 'join_date' => '2020-03-01', 'membership_status' => 'suspended',
    ]);

    $token = (string) $this->postJson('/api/technology-provider-member/auth', [
        'source_identification_number' => 'KDKMP-TNG-TEST-SIN',
    ])->json('token');

    $this->postJson('/api/technology-provider-member/sync-cooperative-member', [
        'data' => SimkopdesCrypto::fromConfig()->encryptJson([
            'nama' => 'Nama Lama', 'jenis_kelamin' => '', 'nik' => '1611050102890001',
            'phone' => null, 'nikop' => '12345678901',
        ]),
    ], ['Authorization' => 'Bearer '.$token])->assertOk();

    $member->refresh();

    expect($member->address)->toBe('Jl. Rumah Anggota 9')
        ->and($member->join_date->toDateString())->toBe('2020-03-01')
        ->and($member->membership_status)->toBe('suspended')
        ->and($member->phone)->toBe('0800')
        ->and($member->gender)->toBe('female');
});
