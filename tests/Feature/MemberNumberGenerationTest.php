<?php

use App\Enums\CooperativeType;
use App\Helpers\NumberGenerator;
use App\Models\Cooperative;
use App\Models\District;
use App\Models\Member;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

function regencyForMemberNumber(): Regency
{
    $province = Province::create(['code' => '36', 'name' => 'Banten']);

    return Regency::create([
        'code' => '3603',
        'name' => 'Kabupaten Tangerang',
        'province_id' => $province->id,
    ]);
}

function districtForMemberNumber(Regency $regency): District
{
    return District::create([
        'code' => '360301',
        'name' => 'Balaraja',
        'regency_id' => $regency->id,
    ]);
}

function villageForMemberNumber(District $district): Village
{
    return Village::create([
        'code' => '3603012008',
        'name' => 'Tobat',
        'district_id' => $district->id,
    ]);
}

it('membuat nomor KOP untuk koperasi umum tanpa desa', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Umum',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $joinDate = Carbon::parse('2026-03-15');
    $number = NumberGenerator::generateMemberNumber($cooperative->id, $joinDate);

    $coopPart = str_pad((string) $cooperative->id, 5, '0', STR_PAD_LEFT);

    expect($number)->toBe("KOP.{$coopPart}.26.0001");
});

it('tidak memakai NIK sebagai nomor anggota', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Umum NIK',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $number = NumberGenerator::generateMemberNumber($cooperative->id, Carbon::parse('2026-01-01'));

    expect($number)->not->toBe('3201234567890123')
        ->and($number)->toStartWith('KOP.');
});

it('menaikkan urutan nomor KOP per koperasi dan tahun', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Urutan',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $coopPart = str_pad((string) $cooperative->id, 5, '0', STR_PAD_LEFT);

    Member::withoutEvents(fn () => Member::query()->create([
        'cooperative_id' => $cooperative->id,
        'member_number' => "KOP.{$coopPart}.26.0001",
        'nik' => '3201234567890123',
        'full_name' => 'Anggota Satu',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '081234567890',
        'membership_status' => 'active',
        'join_date' => '2026-01-01',
    ]));

    $number = NumberGenerator::generateMemberNumber($cooperative->id, Carbon::parse('2026-06-01'));

    expect($number)->toBe("KOP.{$coopPart}.26.0002");
});

it('membuat nomor KMP untuk koperasi kdkmp dengan desa', function (): void {
    $regency = regencyForMemberNumber();
    $district = districtForMemberNumber($regency);
    $village = villageForMemberNumber($district);

    $cooperative = Cooperative::create([
        'village_id' => $village->id,
        'name' => 'KDKMP Tobat',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $number = NumberGenerator::generateMemberNumber($cooperative->id, Carbon::parse('2026-05-01'));

    expect($number)->toBe('KMP.01.2008.26.0001');
});

it('membuat nomor KMP fallback tanpa desa', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'KDKMP Tanpa Desa',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $coopPart = str_pad((string) $cooperative->id, 5, '0', STR_PAD_LEFT);
    $number = NumberGenerator::generateMemberNumber($cooperative->id, Carbon::parse('2026-02-01'));

    expect($number)->toBe("KMP.{$coopPart}.26.0001");
});

it('menggunakan tahun dari join_date', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Tahun',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $coopPart = str_pad((string) $cooperative->id, 5, '0', STR_PAD_LEFT);

    $number2025 = NumberGenerator::generateMemberNumber($cooperative->id, Carbon::parse('2025-12-31'));
    $number2026 = NumberGenerator::generateMemberNumber($cooperative->id, Carbon::parse('2026-01-01'));

    expect($number2025)->toBe("KOP.{$coopPart}.25.0001")
        ->and($number2026)->toBe("KOP.{$coopPart}.26.0001");
});

it('regenerasi nomor anggota per koperasi via command', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Regen',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $coopPart = str_pad((string) $cooperative->id, 5, '0', STR_PAD_LEFT);

    Member::withoutEvents(fn () => Member::query()->create([
        'cooperative_id' => $cooperative->id,
        'member_number' => 'LEGACY-001',
        'nik' => '3201234567890123',
        'full_name' => 'Anggota Lama',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '081234567890',
        'membership_status' => 'active',
        'join_date' => '2026-04-10',
    ]));

    $this->artisan('members:regenerate-numbers', ['--cooperative' => (string) $cooperative->id])
        ->assertSuccessful();

    expect(Member::query()->where('membership_status', 'active')->first()?->member_number)
        ->toBe("KOP.{$coopPart}.26.0001");
});

it('melewati anggota pending saat regenerasi nomor', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Pending',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $coopPart = str_pad((string) $cooperative->id, 5, '0', STR_PAD_LEFT);

    Member::withoutEvents(fn () => Member::query()->create([
        'cooperative_id' => $cooperative->id,
        'member_number' => 'ACTIVE-OLD',
        'nik' => '3201234567890123',
        'full_name' => 'Anggota Active',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '081234567890',
        'membership_status' => 'active',
        'join_date' => '2026-04-10',
    ]));

    Member::withoutEvents(fn () => Member::query()->create([
        'cooperative_id' => $cooperative->id,
        'member_number' => null,
        'nik' => '3209876543210001',
        'full_name' => 'Anggota Pending',
        'gender' => 'female',
        'address' => 'Alamat',
        'phone' => '081234567891',
        'membership_status' => 'pending',
    ]));

    $this->artisan('members:regenerate-numbers', ['--cooperative' => (string) $cooperative->id])
        ->assertSuccessful();

    expect(Member::query()->where('membership_status', 'active')->first()?->member_number)
        ->toBe("KOP.{$coopPart}.26.0001")
        ->and(Member::query()->where('membership_status', 'pending')->first()?->member_number)->toBeNull();
});
