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

it('mem-paginate daftar koperasi umum', function (): void {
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
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('pagination.current_page', 2)
        ->assertJsonPath('pagination.per_page', 10)
        ->assertJsonPath('pagination.total', 20)
        ->assertJsonPath('pagination.last_page', 2);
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
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Koperasi Sejahtera Bersama')
        ->assertJsonPath('pagination.total', 1);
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
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.legal_number', 'AHU-UNIK-999');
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
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'KDKMP Desa Test');
});

it('menolak kdkmp tanpa village_id', function (): void {
    $response = $this->getJson('/api/auth/cooperatives?type=kdkmp');

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['village_id']);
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
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('pagination.total', 0);
});
