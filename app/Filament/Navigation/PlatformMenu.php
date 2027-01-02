<?php

namespace App\Filament\Navigation;

use App\Filament\Clusters\Pengaturan\PengaturanCluster;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\ChartOfAccounts\ChartOfAccountResource;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\MonitoringResource;
use App\Filament\Resources\Districts\DistrictResource;
use App\Filament\Resources\ProgramTypes\ProgramTypeResource;
use App\Filament\Resources\Provinces\ProvinceResource;
use App\Filament\Resources\Regencies\RegencyResource;
use App\Filament\Resources\ShuAllocationTypes\ShuAllocationTypeResource;
use App\Filament\Resources\Villages\VillageResource;
use App\Support\Brand;
use Filament\Navigation\NavigationGroup;

/**
 * Menu platform yang biasanya ada di panel dinas, dipasang di panel ops untuk brand yang menutup panel dinas.
 * Untuk brand lain semuanya kosong, sehingga pembagian menu antar panel tidak berubah.
 */
final class PlatformMenu
{
    /**
     * @return list<class-string>
     */
    public static function resources(): array
    {
        if (! Brand::hasPlatformMenuInOps()) {
            return [];
        }

        return [
            CooperativeResource::class,
            MonitoringResource::class,
            ArticleResource::class,
            ProgramTypeResource::class,
            ChartOfAccountResource::class,
            ShuAllocationTypeResource::class,
            ProvinceResource::class,
            RegencyResource::class,
            DistrictResource::class,
            VillageResource::class,
            config('filament-logger.activity_resource'),
        ];
    }

    /**
     * Kode akun dan alokasi SHU memakai alamat di dalam cluster Pengaturan.
     *
     * @return list<class-string>
     */
    public static function clusters(): array
    {
        return Brand::hasPlatformMenuInOps() ? [PengaturanCluster::class] : [];
    }

    /**
     * @return list<NavigationGroup>
     */
    public static function leadingGroups(): array
    {
        return Brand::hasPlatformMenuInOps()
            ? [NavigationGroup::make()->label('Manajemen Koperasi')]
            : [];
    }

    /**
     * @return list<NavigationGroup>
     */
    public static function trailingGroups(): array
    {
        if (! Brand::hasPlatformMenuInOps()) {
            return [];
        }

        return [
            NavigationGroup::make()->label('Konten & Edukasi'),
            NavigationGroup::make()->label('Master Data'),
            NavigationGroup::make()->label('Data Wilayah')->icon('heroicon-o-map'),
        ];
    }
}
