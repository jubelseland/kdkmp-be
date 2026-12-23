<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class HomePage extends Page
{
    protected string $view = 'filament.pages.home-page';

    protected static ?string $title = 'Halaman Beranda';

    protected static ?string $navigationLabel = 'Halaman Beranda';

    protected static ?int $navigationSort = -1;

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-home';
    }

    /** Tidak tampil di sidebar: beranda dibuka lewat logo panel (dan menu pengguna di panel dinas). */
    protected static bool $shouldRegisterNavigation = false;

    public static function getNavigationUrl(): string
    {
        return route('home');
    }
}
