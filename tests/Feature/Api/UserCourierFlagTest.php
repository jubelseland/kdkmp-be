<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Courier;
use App\Models\User;

it('menandai akun kurir di response login dan profil', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-penanda-kurir',
        'name' => 'Koperasi Penanda Kurir',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);
    $login = fn () => $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password']);

    $login()->assertOk()->assertJsonPath('data.user.is_courier', false);

    $courier = Courier::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $user->id,
        'code' => 'KR-FLAG',
        'name' => 'Kurir Penanda',
        'nik' => '3200000000000001',
        'phone' => '081200000001',
        'vehicle_type' => 'motorcycle',
        'vehicle_number' => 'B 1234 CD',
        'photo' => 'couriers/photos/uji.jpg',
        'ktp' => 'couriers/ktp/uji.jpg',
    ]);

    $token = $login()->assertOk()->assertJsonPath('data.user.is_courier', true)->json('data.access_token');

    $courier->delete();

    $this->withToken($token)->getJson('/api/v1/auth/profile')
        ->assertOk()
        ->assertJsonPath('data.is_courier', false);
});
