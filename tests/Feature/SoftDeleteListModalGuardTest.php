<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Courier;
use App\Models\Member;
use App\Models\SavingType;
use App\Models\ShuPeriod;
use App\Models\User;
use App\Services\CourierAdminCreateService;
use App\Services\MemberAdminCreateService;
use App\Services\SavingTypeService;
use App\Services\ShuPeriodAdminCreateService;
use App\Services\UserAdminCreateService;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;

it('merestore saving type soft-deleted via service (path list modal)', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-st-modal-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi ST Modal',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $deleted = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'simpanan-pokok',
        'minimum_amount' => 5000,
        'is_mandatory' => true,
        'is_withdrawable' => false,
        'is_auto_generate_monthly' => false,
        'is_active' => true,
    ]);
    $deleted->delete();

    $result = app(SavingTypeService::class)->createOrRestore([
        'name' => 'Simpanan Pokok',
        'code' => 'simpanan-pokok',
        'minimum_amount' => 10000,
        'is_mandatory' => true,
        'is_withdrawable' => false,
        'is_auto_generate_monthly' => false,
        'description' => 'Diperbarui',
    ], $cooperative->id);

    expect($result->restored)->toBeTrue()
        ->and($result->savingType->id)->toBe($deleted->id)
        ->and((float) $result->savingType->minimum_amount)->toBe(10000.0)
        ->and($result->savingType->deleted_at)->toBeNull();
});

it('menolak saving type jika code aktif sudah ada', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-st-dup-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi ST Dup',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'simpanan-pokok',
        'minimum_amount' => 5000,
        'is_active' => true,
    ]);

    expect(fn () => app(SavingTypeService::class)->createOrRestore([
        'name' => 'Simpanan Pokok',
        'code' => 'simpanan-pokok',
        'minimum_amount' => 10000,
    ], $cooperative->id))->toThrow(ValidationException::class);
});

it('merestore member soft-deleted via service (path list modal)', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-member-modal-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Member Modal',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $deleted = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3120990009898994',
        'full_name' => 'Anggota Lama',
        'gender' => 'male',
        'address' => 'Alamat lama',
        'phone' => '081111111111',
        'membership_status' => 'inactive',
    ]);
    $deleted->delete();

    $result = app(MemberAdminCreateService::class)->createOrRestore([
        'nik' => '3120990009898994',
        'full_name' => 'Hahaha',
        'phone' => '081234567890',
        'gender' => 'male',
        'address' => 'Jl. Tes',
        'join_date' => '2026-08-01',
    ], $cooperative->id);

    expect($result->restored)->toBeTrue()
        ->and($result->member->id)->toBe($deleted->id)
        ->and($result->member->full_name)->toBe('Hahaha')
        ->and($result->member->membership_status)->toBe('pending')
        ->and($result->member->deleted_at)->toBeNull();
});

it('merestore courier soft-deleted via service dan generate code saat create baru', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-courier-modal-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Courier Modal',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $deleted = Courier::create([
        'cooperative_id' => $cooperative->id,
        'code' => '2608000001',
        'name' => 'Kurir Lama',
        'nik' => '3201010101010001',
        'phone' => '081111111111',
        'vehicle_type' => 'motorcycle',
        'photo' => 'couriers/photos/lama.jpg',
        'ktp' => 'couriers/ktp/lama.jpg',
        'is_active' => true,
    ]);
    $deleted->delete();

    $restored = app(CourierAdminCreateService::class)->createOrRestore([
        'name' => 'Kurir Baru',
        'nik' => '3201010101010001',
        'phone' => '081234567890',
        'vehicle_type' => 'motorcycle',
        'photo' => 'couriers/photos/baru.jpg',
        'ktp' => 'couriers/ktp/baru.jpg',
        'is_active' => true,
    ], $cooperative->id);

    expect($restored->restored)->toBeTrue()
        ->and($restored->courier->id)->toBe($deleted->id)
        ->and($restored->courier->name)->toBe('Kurir Baru')
        ->and($restored->courier->code)->toBe('2608000001')
        ->and($restored->courier->deleted_at)->toBeNull();

    $created = app(CourierAdminCreateService::class)->createOrRestore([
        'name' => 'Kurir Lain',
        'nik' => '3201010101010002',
        'phone' => '081222222222',
        'vehicle_type' => 'bicycle',
        'photo' => 'couriers/photos/lain.jpg',
        'ktp' => 'couriers/ktp/lain.jpg',
        'is_active' => true,
        'user' => [
            'name' => 'Akun Kurir',
            'email' => 'kurir.restore.'.uniqid().'@example.com',
            'password' => 'password123',
        ],
    ], $cooperative->id);

    expect($created->restored)->toBeFalse()
        ->and($created->courier->code)->not->toBeEmpty()
        ->and($created->courier->user_id)->not->toBeNull()
        ->and($created->plainPassword)->toBe('password123');
});

it('merestore user soft-deleted via service (path list modal)', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-user-modal-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi User Modal',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $email = 'user.restore.'.uniqid().'@example.com';

    $deleted = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'name' => 'User Lama',
        'email' => $email,
        'status' => User::STATUS_APPROVED,
    ]);
    $deleted->delete();

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));

    $result = app(UserAdminCreateService::class)->createOrRestore([
        'cooperative_id' => $cooperative->id,
        'name' => 'User Baru',
        'email' => $email,
        'password' => 'password123',
    ], User::factory()->dinas()->create());

    expect($result->restored)->toBeTrue()
        ->and($result->user->id)->toBe($deleted->id)
        ->and($result->user->name)->toBe('User Baru')
        ->and($result->user->deleted_at)->toBeNull()
        ->and($result->user->status)->toBe(User::STATUS_APPROVED);
});

it('menolak user jika email aktif sudah ada', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-user-dup-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi User Dup',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $email = 'user.active.'.uniqid().'@example.com';

    User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'email' => $email,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $actor = User::factory()->dinas()->create();

    expect(fn () => app(UserAdminCreateService::class)->createOrRestore([
        'cooperative_id' => $cooperative->id,
        'name' => 'Duplikat',
        'email' => $email,
        'password' => 'password123',
    ], $actor))->toThrow(ValidationException::class);
});

it('merestore shu period soft-deleted via service (path list modal)', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-shu-modal-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi SHU Modal',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $deleted = ShuPeriod::create([
        'cooperative_id' => $cooperative->id,
        'period_year' => 2025,
        'period_start_date' => '2025-01-01',
        'period_end_date' => '2025-12-31',
        'status' => 'calculated',
        'shu_amount' => 1000000,
    ]);
    $deleted->delete();

    $result = app(ShuPeriodAdminCreateService::class)->createOrRestore([
        'period_year' => 2025,
        'period_start_date' => '2025-01-01',
        'period_end_date' => '2025-12-31',
        'notes' => 'Dipulihkan',
    ], $cooperative->id);

    expect($result->restored)->toBeTrue()
        ->and($result->shuPeriod->id)->toBe($deleted->id)
        ->and($result->shuPeriod->status)->toBe('draft')
        ->and((float) $result->shuPeriod->shu_amount)->toBe(0.0)
        ->and($result->shuPeriod->notes)->toBe('Dipulihkan')
        ->and($result->shuPeriod->deleted_at)->toBeNull();
});
