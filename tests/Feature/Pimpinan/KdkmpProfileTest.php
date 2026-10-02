<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Models\Cooperative;
use App\Models\CooperativeOfficial;
use App\Models\District;
use App\Models\Member;
use App\Models\Province;
use App\Models\Regency;
use App\Models\User;
use App\Models\Village;
use App\Services\Pimpinan\KdkmpOverviewService;
use Database\Seeders\PimpinanRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeKdkmp(string $slug, ?int $villageId, string $status = 'active'): Cooperative
{
    return Cooperative::create([
        'name' => 'Koperasi '.$slug,
        'slug' => $slug,
        'village_id' => $villageId,
        'status' => $status,
        'type' => CooperativeType::KDKMP,
    ]);
}

it('membatasi query panel pimpinan hanya ke koperasi KDKMP', function (): void {
    $suffix = uniqid('', true);

    $kdkmp = makeKdkmp('kdkmp-pimpinan-'.$suffix, null);
    $umum = Cooperative::create([
        'name' => 'Koperasi Umum '.$suffix,
        'slug' => 'umum-pimpinan-'.$suffix,
        'village_id' => null,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));

    $scoped = CooperativeResource::getEloquentQuery()
        ->whereIn('id', [$kdkmp->id, $umum->id]);

    expect($scoped->count())->toBe(1)
        ->and($scoped->value('id'))->toBe($kdkmp->id);
});

it('menolak akses daftar koperasi untuk user pimpinan tanpa role', function (): void {
    $user = User::factory()->pimpinan()->create();

    $this->actingAs($user)
        ->get(CooperativeResource::getUrl('index', panel: 'pimpinan'))
        ->assertForbidden();
});

it('mengizinkan akses baca daftar dan profil koperasi untuk user pimpinan dengan role pimpinan', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    $cooperative = makeKdkmp('kdkmp-read-'.uniqid('', true), null);

    $user = User::factory()->pimpinan()->create();
    $user->assignRole('pimpinan');

    $this->actingAs($user)
        ->get(CooperativeResource::getUrl('index', panel: 'pimpinan'))
        ->assertOk();

    $this->actingAs($user)
        ->get(CooperativeResource::getUrl('view', ['record' => $cooperative], panel: 'pimpinan'))
        ->assertOk();
});

it('menolak akses buat dan ubah koperasi untuk user pimpinan meski punya role pimpinan', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    $cooperative = makeKdkmp('kdkmp-mutate-'.uniqid('', true), null);

    $user = User::factory()->pimpinan()->create();
    $user->assignRole('pimpinan');

    $this->actingAs($user)
        ->get(CooperativeResource::getUrl('create', panel: 'pimpinan'))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(CooperativeResource::getUrl('edit', ['record' => $cooperative], panel: 'pimpinan'))
        ->assertForbidden();
});

it('menghitung ringkasan KDKMP sesuai fixture', function (): void {
    $suffix = (string) random_int(1000, 9999);

    $province = Province::create(['code' => substr($suffix, 0, 2), 'name' => 'Provinsi '.$suffix]);
    $regency = Regency::create(['code' => $suffix, 'name' => 'Kabupaten '.$suffix, 'province_id' => $province->id]);
    $districtA = District::create(['code' => 'A'.$suffix, 'name' => 'Kecamatan A '.$suffix, 'regency_id' => $regency->id]);
    $districtB = District::create(['code' => 'B'.$suffix, 'name' => 'Kecamatan B '.$suffix, 'regency_id' => $regency->id]);
    $villageA = Village::create(['code' => 'VA'.$suffix, 'name' => 'Desa A '.$suffix, 'district_id' => $districtA->id]);
    $villageB = Village::create(['code' => 'VB'.$suffix, 'name' => 'Desa B '.$suffix, 'district_id' => $districtB->id]);

    $active = makeKdkmp('ringkasan-aktif-'.$suffix, $villageA->id, 'active');
    $inactive = makeKdkmp('ringkasan-nonaktif-'.$suffix, $villageB->id, 'inactive');

    Member::create([
        'cooperative_id' => $active->id,
        'full_name' => 'Anggota 1',
        'member_number' => 'M1-'.$suffix,
        'membership_status' => 'active',
    ]);
    Member::create([
        'cooperative_id' => $active->id,
        'full_name' => 'Anggota 2',
        'member_number' => 'M2-'.$suffix,
        'membership_status' => 'active',
    ]);

    CooperativeOfficial::create([
        'cooperative_id' => $active->id,
        'nik' => '1'.$suffix,
        'name' => 'Ketua',
        'position' => 'Ketua',
        'board_role' => 'PENGURUS',
    ]);
    CooperativeOfficial::create([
        'cooperative_id' => $active->id,
        'nik' => '2'.$suffix,
        'name' => 'Pengawas',
        'position' => 'Ketua Pengawas',
        'board_role' => 'PENGAWAS',
    ]);
    CooperativeOfficial::create([
        'cooperative_id' => $inactive->id,
        'nik' => '3'.$suffix,
        'name' => 'Pengurus Nonaktif',
        'position' => 'Ketua',
        'board_role' => 'PENGURUS',
    ]);

    $service = app(KdkmpOverviewService::class);

    $summary = $service->summary();

    expect($summary['target'])->toBe(KdkmpOverviewService::TARGET_TOTAL)
        ->and($summary['total'])->toBeGreaterThanOrEqual(2)
        ->and($summary['active'])->toBeGreaterThanOrEqual(1)
        ->and($summary['members'])->toBeGreaterThanOrEqual(2)
        ->and($summary['pengurus'])->toBeGreaterThanOrEqual(2)
        ->and($summary['pengawas'])->toBeGreaterThanOrEqual(1);

    $perDistrict = $service->perDistrict();

    $rowA = $perDistrict->firstWhere('district_id', $districtA->id);
    $rowB = $perDistrict->firstWhere('district_id', $districtB->id);

    expect($rowA)->not->toBeNull()
        ->and($rowA['total'])->toBe(1)
        ->and($rowA['active'])->toBe(1)
        ->and($rowB)->not->toBeNull()
        ->and($rowB['total'])->toBe(1)
        ->and($rowB['active'])->toBe(0);
});
