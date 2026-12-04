<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\CooperativeMenu;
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

    /** Di panel dinas tautan ini ada di menu pengguna (lihat DinasMenu). */
    public static function shouldRegisterNavigation(): bool
    {
        return CooperativeMenu::isCooperativePanel();
    }

    public static function getNavigationUrl(): string
    {
        return route('home');
    }
}
