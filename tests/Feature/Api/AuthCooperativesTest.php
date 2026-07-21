<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createVillageForCooperativeTest(): Village
{
    $province = Province::create(['code' => '36', 'name' => 'Banten']);
    $regency = Regency::create(['code' => '3601', 'name' => 'Tangerang', 'province_id' => $province->id]);
    $district = District::create(['code' => '360101', 'name' => 'Kecamatan', 'regency_id' => $regency->id]);

    return Village::create(['code' => '36010101', 'name' => 'Desa Test', 'district_id' => $district->id]);
}

it('mem-paginate daftar koperasi umum dengan meta.pagination', function (): void {
    foreach (range(1, 20) as $index) {
        Cooperative::create([
            'village_id' => null,
            'name' => sprintf('Koperasi Umum %02d', $index),
            'type' => CooperativeType::Umum->value,
            'status' => 'active',
        ]);
    }

    $response = $this->getJson('/api/auth/cooperatives?type=umum&per_page=10&page=2');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonCount(10, 'data.cooperatives')
        ->assertJsonPath('meta.pagination.current_page', 2)
        ->assertJsonPath('meta.pagination.per_page', 10)
        ->assertJsonPath('meta.pagination.total', 20)
        ->assertJsonPath('meta.pagination.last_page', 2)
        ->assertJsonStructure([
            'data' => [
                'cooperatives' => [
                    [
                        'id',
                        'name',
                        'legal_number',
                        'address',
                        'phone',
                        'email',
                        'village_id',
                        'type',
                    ],
                ],
            ],
            'meta' => [
                'pagination' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                    'from',
                    'to',
                ],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
        ])
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.pagination');
});

it('mencari koperasi umum berdasarkan nama', function (): void {
    Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Sejahtera Bersama',
        'legal_number' => 'AHU-001',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Makmur Jaya',
        'legal_number' => 'AHU-002',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $response = $this->getJson('/api/auth/cooperatives?type=umum&search=Sejahtera');

    $response->assertSuccessful()
        ->assertJsonCount(1, 'data.cooperatives')
        ->assertJsonPath('data.cooperatives.0.name', 'Koperasi Sejahtera Bersama')
        ->assertJsonPath('meta.pagination.total', 1);
});

it('mencari koperasi umum berdasarkan nomor badan hukum', function (): void {
    Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Alpha',
        'legal_number' => 'AHU-UNIK-999',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Beta',
        'legal_number' => 'AHU-002',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $response = $this->getJson('/api/auth/cooperatives?type=umum&search=UNIK-999');

    $response->assertSuccessful()
        ->assertJsonCount(1, 'data.cooperatives')
        ->assertJsonPath('data.cooperatives.0.legal_number', 'AHU-UNIK-999');
});

it('memfilter koperasi kdkmp berdasarkan desa', function (): void {
    $village = createVillageForCooperativeTest();

    Cooperative::create([
        'village_id' => $village->id,
        'name' => 'KDKMP Desa Test',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    Cooperative::create([
        'village_id' => null,
        'name' => 'KDKMP Lain',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $response = $this->getJson('/api/auth/cooperatives?type=kdkmp&village_id='.$village->id);

    $response->assertSuccessful()
        ->assertJsonCount(1, 'data.cooperatives')
        ->assertJsonPath('data.cooperatives.0.name', 'KDKMP Desa Test');
});

it('menolak kdkmp tanpa village_id', function (): void {
    $response = $this->getJson('/api/auth/cooperatives?type=kdkmp');

    $response->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors(['village_id']);
});

it('menolak filter tidak valid', function (): void {
    $this->getJson('/api/auth/cooperatives?type=lainnya')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['type']]);

    $this->getJson('/api/auth/cooperatives?type=umum&per_page=101')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['per_page']]);
});

it('tidak menampilkan koperasi nonaktif', function (): void {
    Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Nonaktif',
        'type' => CooperativeType::Umum->value,
        'status' => 'inactive',
    ]);

    $response = $this->getJson('/api/auth/cooperatives?type=umum&search=Nonaktif');

    $response->assertSuccessful()
        ->assertJsonCount(0, 'data.cooperatives')
        ->assertJsonPath('meta.pagination.total', 0);
});

it('mengembalikan lokasi koperasi dan code not found', function (): void {
    $village = createVillageForCooperativeTest();

    $cooperative = Cooperative::create([
        'village_id' => $village->id,
        'name' => 'KDKMP Lokasi',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $this->getJson('/api/auth/cooperative-location?cooperative_id='.$cooperative->id)
        ->assertSuccessful()
        ->assertJsonPath('data.cooperative.name', 'KDKMP Lokasi')
        ->assertJsonPath('data.location.village.name', 'Desa Test')
        ->assertJsonPath('data.location.province.name', 'Banten');

    $this->getJson('/api/auth/cooperative-location?cooperative_id=999999')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['cooperative_id']]);
});

it('memvalidasi parameter lokasi wilayah', function (): void {
    $this->getJson('/api/auth/regencies')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['province_id']]);

    $this->getJson('/api/auth/districts')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['regency_id']]);

    $this->getJson('/api/auth/villages')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['district_id']]);
});
