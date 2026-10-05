<?php

use App\Console\Commands\ConvertMemberNumbers;
use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\District;
use App\Models\Member;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function convertNumbersCooperative(?Village $village = null): Cooperative
{
    return Cooperative::create([
        'village_id' => $village?->id,
        'name' => 'Koperasi Konversi '.uniqid(),
        'type' => $village ? CooperativeType::KDKMP->value : CooperativeType::Umum->value,
        'status' => 'active',
    ]);
}

function convertNumbersVillage(): Village
{
    $province = Province::create(['code' => '36', 'name' => 'Banten']);
    $regency = Regency::create(['code' => '3603', 'name' => 'Kabupaten Tangerang', 'province_id' => $province->id]);
    $district = District::create(['code' => '360327', 'name' => 'Solear', 'regency_id' => $regency->id]);

    return Village::create(['code' => '3603272003', 'name' => 'Desa Cikuya', 'district_id' => $district->id]);
}

function convertNumbersMember(Cooperative $cooperative, ?string $memberNumber, string $joinDate = '2026-01-01'): Member
{
    return Member::withoutEvents(fn () => Member::query()->create([
        'cooperative_id' => $cooperative->id,
        'member_number' => $memberNumber,
        'nik' => '32'.random_int(10000000000000, 99999999999999),
        'full_name' => 'Anggota '.uniqid(),
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '0812'.random_int(10000000, 99999999),
        'membership_status' => 'active',
        'join_date' => $joinDate,
    ]));
}

it('mengonversi format lama ke 12 digit tanpa mengubah urutan', function (string $legacy, string $expected): void {
    expect(ConvertMemberNumbers::convert($legacy))->toBe($expected);
})->with([
    'KDKMP dengan desa' => ['KMP.27.2003.26.0111', '272003260111'],
    'KDKMP tanpa desa' => ['KMP.00123.26.0005', '900123260005'],
    'Koperasi umum' => ['KOP.00123.25.0042', '900123250042'],
    'sudah format baru' => ['272003260111', '272003260111'],
]);

it('menolak format yang tidak dikenali', function (string $memberNumber): void {
    expect(ConvertMemberNumbers::convert($memberNumber))->toBeNull();
})->with([
    'bebas' => ['LEGACY-001'],
    'kecamatan 00' => ['KMP.00.2003.26.0001'],
    'kurang digit' => ['KMP.27.203.26.0001'],
]);

it('tidak mengubah database saat dry-run', function (): void {
    $member = convertNumbersMember(convertNumbersCooperative(convertNumbersVillage()), 'KMP.27.2003.26.0111');

    $this->artisan('members:convert-numbers', ['--dry-run' => true])->assertSuccessful();

    expect($member->fresh()->member_number)->toBe('KMP.27.2003.26.0111');
});

it('mengonversi nomor lama termasuk anggota yang sudah dihapus', function (): void {
    $village = convertNumbersVillage();
    $withVillage = convertNumbersMember(convertNumbersCooperative($village), 'KMP.27.2003.26.0111');
    $umumCooperative = convertNumbersCooperative();
    $umum = convertNumbersMember($umumCooperative, sprintf('KOP.%05d.26.0005', $umumCooperative->id));
    $trashed = convertNumbersMember(convertNumbersCooperative($village), 'KMP.27.2003.26.0112');
    $trashed->delete();

    $this->artisan('members:convert-numbers')->assertSuccessful();

    expect($withVillage->fresh()->member_number)->toBe('272003260111')
        ->and($umum->fresh()->member_number)->toBe(sprintf('9%05d260005', $umumCooperative->id))
        ->and(Member::withTrashed()->find($trashed->id)->member_number)->toBe('272003260112');
});

it('membiarkan anggota bentrok dan format asing tanpa --reassign', function (): void {
    $cooperative = convertNumbersCooperative(convertNumbersVillage());
    $existing = convertNumbersMember($cooperative, '272003260001');
    $conflicting = convertNumbersMember($cooperative, 'KMP.27.2003.26.0001');
    $unknown = convertNumbersMember($cooperative, 'LEGACY-001');

    $this->artisan('members:convert-numbers')
        ->expectsOutputToContain('Jalankan ulang dengan --reassign')
        ->assertSuccessful();

    expect($existing->fresh()->member_number)->toBe('272003260001')
        ->and($conflicting->fresh()->member_number)->toBe('KMP.27.2003.26.0001')
        ->and($unknown->fresh()->member_number)->toBe('LEGACY-001');
});

it('memberi nomor baru untuk anggota bentrok dan format asing dengan --reassign', function (): void {
    $cooperative = convertNumbersCooperative(convertNumbersVillage());
    $existing = convertNumbersMember($cooperative, '272003260001');
    $conflicting = convertNumbersMember($cooperative, 'KMP.27.2003.26.0001');
    $unknown = convertNumbersMember($cooperative, 'LEGACY-001');

    $this->artisan('members:convert-numbers', ['--reassign' => true])->assertSuccessful();

    expect($existing->fresh()->member_number)->toBe('272003260001')
        ->and($conflicting->fresh()->member_number)->toBe('272003260002')
        ->and($unknown->fresh()->member_number)->toBe('272003260003');
});

it('menolak member_number duplikat lintas koperasi', function (): void {
    $village = convertNumbersVillage();
    convertNumbersMember(convertNumbersCooperative($village), '272003260001');

    expect(fn () => convertNumbersMember(convertNumbersCooperative($village), '272003260001'))
        ->toThrow(UniqueConstraintViolationException::class);
});
