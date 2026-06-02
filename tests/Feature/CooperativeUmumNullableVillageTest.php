<?php

use App\Enums\CooperativeType;
use App\Helpers\NumberGenerator;
use App\Models\Cooperative;
use App\Models\Member;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

it('menyimpan koperasi umum dengan village_id null', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Umum Tanpa Desa',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    expect($cooperative->fresh()->village_id)->toBeNull()
        ->and($cooperative->fresh()->type)->toBe(CooperativeType::Umum);
});

it('membuat nomor anggota format KOP saat koperasi tidak punya desa', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Umum Nomor Anggota',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $number = NumberGenerator::generateMemberNumber($cooperative->id, Carbon::parse('2026-01-01'));

    $coopPart = str_pad((string) $cooperative->id, 5, '0', STR_PAD_LEFT);

    expect($number)->toBe("KOP.{$coopPart}.26.0001");
});

it('menaikkan urutan nomor anggota per koperasi tanpa desa', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Urutan Anggota',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $coopPart = str_pad((string) $cooperative->id, 5, '0', STR_PAD_LEFT);

    Member::withoutEvents(fn () => Member::query()->create([
        'cooperative_id' => $cooperative->id,
        'member_number' => "KOP.{$coopPart}.26.0001",
        'nik' => null,
        'full_name' => 'Anggota Satu',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '081234567890',
        'membership_status' => 'active',
        'join_date' => '2026-01-01',
    ]));

    expect(NumberGenerator::generateMemberNumber($cooperative->id, Carbon::parse('2026-01-01')))
        ->toBe("KOP.{$coopPart}.26.0002");
});

it('mengizinkan nik sama di koperasi berbeda', function (): void {
    $coopA = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi A NIK',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $coopB = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi B NIK',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    Member::withoutEvents(fn () => Member::query()->create([
        'cooperative_id' => $coopA->id,
        'member_number' => 'A-0001',
        'nik' => '3201234567890123',
        'full_name' => 'Anggota A',
        'gender' => 'male',
        'address' => 'Alamat A',
        'phone' => '081111111111',
        'membership_status' => 'active',
    ]));

    Member::withoutEvents(fn () => Member::query()->create([
        'cooperative_id' => $coopB->id,
        'member_number' => 'B-0001',
        'nik' => '3201234567890123',
        'full_name' => 'Anggota B',
        'gender' => 'female',
        'address' => 'Alamat B',
        'phone' => '082222222222',
        'membership_status' => 'active',
    ]));

    expect(Member::query()->where('nik', '3201234567890123')->count())->toBe(2);
});

it('menolak nik duplikat pada koperasi yang sama', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi C NIK',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    Member::withoutEvents(fn () => Member::query()->create([
        'cooperative_id' => $cooperative->id,
        'member_number' => 'C-0001',
        'nik' => '3209876543210001',
        'full_name' => 'Anggota Pertama',
        'gender' => 'male',
        'address' => 'Alamat C',
        'phone' => '083333333333',
        'membership_status' => 'active',
    ]));

    $this->expectException(QueryException::class);

    Member::withoutEvents(fn () => Member::query()->create([
        'cooperative_id' => $cooperative->id,
        'member_number' => 'C-0002',
        'nik' => '3209876543210001',
        'full_name' => 'Anggota Kedua',
        'gender' => 'female',
        'address' => 'Alamat C2',
        'phone' => '084444444444',
        'membership_status' => 'active',
    ]));
});
