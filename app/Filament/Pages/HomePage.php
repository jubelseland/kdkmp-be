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

    public static function getNavigationUrl(): string
    {
        return route('home');
    }
}
