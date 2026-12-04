<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\CooperativeDocumentTypes\CooperativeDocumentTypeResource;
use App\Filament\Resources\CourierEducationContents\CourierEducationContentResource;
use App\Filament\Resources\Districts\DistrictResource;
use App\Filament\Resources\ProgramTypes\ProgramTypeResource;
use App\Filament\Resources\Provinces\ProvinceResource;
use App\Filament\Resources\Regencies\RegencyResource;
use App\Filament\Resources\ReportingPeriods\ReportingPeriodResource;
use App\Filament\Resources\Villages\VillageResource;
use App\Models\Cooperative;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

dataset('platform resources', [
    ProvinceResource::class,
    RegencyResource::class,
    DistrictResource::class,
    VillageResource::class,
    ReportingPeriodResource::class,
    CooperativeDocumentTypeResource::class,
    ArticleResource::class,
    CourierEducationContentResource::class,
    ProgramTypeResource::class,
]);

dataset('cooperative panels', [
    'admin KDKMP' => ['admin', CooperativeType::KDKMP],
    'koperasi eksisting' => ['koperasi', CooperativeType::Umum],
]);

function enterCooperativePanel(string $panelId, CooperativeType $type): Cooperative
{
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Platform',
        'slug' => 'koperasi-platform-'.$panelId,
        'status' => 'active',
        'type' => $type,
    ]);

    test()->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel($panelId));
    Filament::setTenant($cooperative, isQuiet: true);

    return $cooperative;
}

it('menolak data platform di panel koperasi, termasuk untuk superadmin', function (string $resource, array $panel) {
    $cooperative = enterCooperativePanel(...$panel);

    expect($resource::canAccess())->toBeFalse();

    $this->withoutVite()
        ->get($resource::getUrl('index', panel: $panel[0], tenant: $cooperative))
        ->assertForbidden();
})->with('platform resources')->with([
    'admin KDKMP' => [['admin', CooperativeType::KDKMP]],
    'koperasi eksisting' => [['koperasi', CooperativeType::Umum]],
]);

it('tetap membuka data platform di panel dinas', function (string $resource) {
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('superadmin'));

    expect($resource::canAccess())->toBeTrue();
})->with('platform resources');

it('tidak menampilkan menu platform dan log aplikasi di panel koperasi', function (string $panelId, CooperativeType $type) {
    enterCooperativePanel($panelId, $type);

    $labels = collect(Filament::getNavigation())
        ->flatMap(fn ($group) => $group->getItems())
        ->map(fn ($item): string => $item->getLabel());

    expect($labels)->toContain('Data Anggota', 'Mitra Tabungan', 'Pengaturan')
        ->not->toContain('Provinsi', 'Kota/Kabupaten', 'Kecamatan', 'Desa/Kelurahan', 'Periode Pelaporan', 'Jenis Dokumen', 'Artikel & Berita', 'Pusat Edukasi Kurir', 'Edukasi Kurir', 'Jenis Tabungan', 'Log Aplikasi')
        ->and(Filament::getPanel($panelId)->hasPlugin('filament-log-viewer'))->toBeFalse();
})->with('cooperative panels');
