<?php

namespace App\Filament\Resources\PrinterSettings\Pages;

use App\Filament\Resources\PrinterSettings\PrinterSettingResource;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Printer struk memakai Bluetooth saja. Sambungannya dibuat di browser perangkat yang dipakai
 * kasir dan diingat di perangkat itu, jadi halaman ini tidak menyimpan apa pun ke database.
 */
class ManagePrinterSetting extends Page
{
    protected static string $resource = PrinterSettingResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Pengaturan Printer';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Hubungkan printer struk Bluetooth dan coba cetak sebelum dipakai di kasir.';
    }

    /**
     * @return array<NavigationItem|NavigationGroup>
     */
    public function getSubNavigation(): array
    {
        $cluster = static::getCluster();

        return $cluster ? $this->generateNavigationItems($cluster::getClusteredComponents()) : [];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.printer-settings.bluetooth-panel'),
        ]);
    }
}
