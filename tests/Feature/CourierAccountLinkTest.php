<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Courier;
use App\Models\User;
use App\Services\CourierAdminCreateService;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $make = fn (string $name): Cooperative => Cooperative::create([
        'village_id' => null,
        'slug' => str($name)->slug().'-'.uniqid(),
        'name' => $name,
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->cooperative = $make('Koperasi Kurir');
    $this->otherCooperative = $make('Koperasi Lain');
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->courierData = fn (array $user): array => [
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Kurir Rangkap',
        'nik' => '3200000000000001',
        'phone' => '081200000001',
        'address' => 'Jalan Uji',
        'ktp' => 'couriers/ktp/uji.jpg',
        'photo' => 'couriers/photos/uji.jpg',
        'sim' => 'couriers/sim/uji.jpg',
        'stnk' => 'couriers/stnk/uji.jpg',
        'vehicle_type' => 'motorcycle',
        'vehicle_number' => 'B 1234 CD',
        'user' => $user,
    ];
});

it('menautkan akun yang sudah ada sebagai kurir', function (): void {
    $result = app(CourierAdminCreateService::class)->createOrRestore(
        ($this->courierData)(['link_user_id' => $this->user->id]),
        $this->cooperative->id,
    );

    expect($result->courier->user_id)->toBe($this->user->id)
        ->and(User::count())->toBe(1);
});

it('menolak menautkan akun koperasi lain atau yang sudah jadi kurir', function (string $case): void {
    $target = $this->user;

    if ($case === 'koperasi lain') {
        $target = User::factory()->create(['cooperative_id' => $this->otherCooperative->id]);
    } else {
        app(CourierAdminCreateService::class)->createOrRestore(
            ($this->courierData)(['link_user_id' => $target->id]),
            $this->cooperative->id,
        );
    }

    expect(fn () => app(CourierAdminCreateService::class)->createOrRestore(
        [...($this->courierData)(['link_user_id' => $target->id]), 'phone' => '081200000002', 'nik' => '3200000000000002', 'vehicle_number' => 'B 9 ZZ'],
        $this->cooperative->id,
    ))->toThrow(ValidationException::class);

    expect(Courier::where('name', 'Kurir Rangkap')->count())->toBe($case === 'koperasi lain' ? 0 : 1);
})->with(['koperasi lain', 'sudah jadi kurir']);
