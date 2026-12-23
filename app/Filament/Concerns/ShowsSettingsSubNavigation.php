<?php

namespace App\Filament\Concerns;

use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;

/**
 * Menu samping Pengaturan untuk halaman formulir. Bawaan Filament hanya menampilkannya
 * di halaman daftar, bukan di halaman buat atau ubah.
 */
trait ShowsSettingsSubNavigation
{
    /**
     * @return array<NavigationItem|NavigationGroup>
     */
    public function getSubNavigation(): array
    {
        $cluster = static::getCluster();

        return $cluster ? $this->generateNavigationItems($cluster::getClusteredComponents()) : [];
    }
}
