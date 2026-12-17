<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Courier;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('mengirim data kendaraan lengkap dan status aktif di profil kurir', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-profil-kurir',
        'name' => 'Koperasi Profil Kurir',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);
    $user->forceFill(['phone_verified_at' => now()])->save();
    Courier::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $user->id,
        'code' => 'KR-PR',
        'name' => 'Ajis',
        'nik' => '3200000000000001',
        'phone' => '085864806651',
        'vehicle_type' => 'motorcycle',
        'vehicle_brand' => 'Honda Beat',
        'vehicle_year' => 2022,
        'vehicle_number' => 'B 1234 CD',
        'ktp' => 'couriers/ktp/ajis.jpg',
        'is_active' => true,
    ]);

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/courier/profile')
        ->assertOk()
        ->assertJsonPath('data.vehicle_type_label', 'Motor')
        ->assertJsonPath('data.vehicle_brand', 'Honda Beat')
        ->assertJsonPath('data.vehicle_year', 2022)
        ->assertJsonPath('data.is_active', true)
        ->assertJsonMissingPath('data.nik')
        ->assertJsonMissingPath('data.ktp');
});
