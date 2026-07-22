<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use App\Services\GeocodingService;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-geocode-'.uniqid(),
        'name' => 'Koperasi Geocode',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);
});

it('mengunci kontrak geocode sukses', function () {
    $this->mock(GeocodingService::class, function ($mock) {
        $mock->shouldReceive('geocode')
            ->once()
            ->with('Jl. Merdeka No. 1 Jakarta', 'id')
            ->andReturn([
                'latitude' => -6.2,
                'longitude' => 106.8,
                'display_name' => 'Jl. Merdeka No. 1, Jakarta',
                'address_details' => ['city' => 'Jakarta'],
            ]);

        $mock->shouldReceive('formatCoordinates')
            ->once()
            ->with(-6.2, 106.8)
            ->andReturn('-6.200000, 106.800000');
    });

    $this->actingAs($this->user)
        ->postJson('/api/geocoding/geocode', [
            'address' => 'Jl. Merdeka No. 1 Jakarta',
        ])
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.latitude', -6.2)
        ->assertJsonPath('data.longitude', 106.8)
        ->assertJsonStructure([
            'data' => [
                'latitude',
                'longitude',
                'display_name',
                'address_details',
                'formatted_coordinates',
            ],
        ]);
});

it('mengunci code geocoding.address_not_found', function () {
    $this->mock(GeocodingService::class, function ($mock) {
        $mock->shouldReceive('geocode')->once()->andReturn(null);
    });

    $this->actingAs($this->user)
        ->postJson('/api/geocoding/geocode', [
            'address' => 'Alamat tidak ada sama sekali xyz',
        ])
        ->assertNotFound()
        ->assertJsonPath('code', 'geocoding.address_not_found');
});

it('mengunci kontrak reverse geocode, validate, dan validation_failed', function () {
    $this->mock(GeocodingService::class, function ($mock) {
        $mock->shouldReceive('reverseGeocode')
            ->once()
            ->with(-6.2, 106.8)
            ->andReturn([
                'address' => 'Jakarta Pusat',
                'address_details' => ['city' => 'Jakarta'],
            ]);

        $mock->shouldReceive('formatCoordinates')
            ->once()
            ->andReturn('-6.200000, 106.800000');

        $mock->shouldReceive('validateCoordinates')
            ->once()
            ->with(-6.2, 106.8)
            ->andReturn(true);
    });

    $this->actingAs($this->user)
        ->postJson('/api/geocoding/reverse-geocode', [
            'latitude' => -6.2,
            'longitude' => 106.8,
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.address', 'Jakarta Pusat');

    $this->actingAs($this->user)
        ->postJson('/api/geocoding/validate-coordinates', [
            'latitude' => -6.2,
            'longitude' => 106.8,
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.is_valid', true);

    $this->actingAs($this->user)
        ->postJson('/api/geocoding/geocode', [])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['address']]);
});
