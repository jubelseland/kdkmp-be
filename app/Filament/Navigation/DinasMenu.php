<?php

namespace App\Filament\Navigation;

use App\Filament\Pages\HomePage;
use Filament\Actions\Action;
use Filament\Navigation\NavigationGroup;

/**
 * Susunan grup menu panel dinas (superadmin dan superadmin-umum), diurutkan menurut pekerjaan
 * harian pembina: koperasi dulu, lalu pengguna, konten, data referensi, wilayah, dan log.
 *
 * Isi tiap grup diatur lewat navigationGroup dan navigationSort di masing-masing resource.
 */
final class DinasMenu
{
    /**
     * @return array<int, NavigationGroup>
     */
    public static function groups(): array
    {
        return [
            NavigationGroup::make()->label('Manajemen Koperasi'),
            NavigationGroup::make()->label('Manajemen Pengguna'),
            NavigationGroup::make()->label('Konten & Edukasi'),
            NavigationGroup::make()->label('Master Data'),
            NavigationGroup::make()
                ->label('Data Wilayah')
                ->icon('heroicon-o-map'),
            NavigationGroup::make()
                ->label('Log & Aktivitas')
                ->icon('heroicon-o-clipboard-document-list'),
        ];
    }

    /**
     * Tautan ke situs publik ada di menu pengguna, bukan di antara menu dashboard.
     */
    public static function homeUserMenuItem(): Action
    {
        return Action::make('home')
            ->label('Halaman Beranda')
            ->url(fn (): string => HomePage::getNavigationUrl())
            ->icon('heroicon-o-home');
    }
}
