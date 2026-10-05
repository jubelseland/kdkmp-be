<?php

namespace App\Filament\Ops\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?int $navigationSort = -4;

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-wrench-screwdriver';
    }

    public static function getNavigationLabel(): string
    {
        return 'Operasional';
    }

    public function getTitle(): string
    {
        return 'Portal operasional platform';
    }
}
