<?php

namespace App\Filament\Clusters\Pengaturan;

use App\Filament\Concerns\InSettingsCluster;
use App\Filament\Navigation\CooperativeMenu;
use App\Filament\Navigation\CooperativeSettings;
use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Halaman setelan dengan menu samping bawaan Filament. Isinya adalah resource yang memakai trait
 * {@see InSettingsCluster}; susunan menu panel koperasi diatur di
 * {@see CooperativeSettings}.
 */
class PengaturanCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $title = CooperativeSettings::MENU_LABEL;

    /** "settings" sudah dipakai halaman profil pengguna. */
    protected static ?string $slug = 'configuration';

    /** Paling bawah di grup Master Data panel dinas. */
    protected static ?int $navigationSort = 9;

    /** Di panel dinas menunya masuk grup Master Data; panel koperasi menaruhnya sendiri paling bawah. */
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return in_array(Filament::getCurrentPanel()?->getId(), CooperativeMenu::PANELS, true)
            ? null
            : 'Master Data';
    }
}
