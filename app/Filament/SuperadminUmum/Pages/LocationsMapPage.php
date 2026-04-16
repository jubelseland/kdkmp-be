<?php

namespace App\Filament\SuperadminUmum\Pages;

use App\Filament\SuperadminUmum\Widgets\LocationsMapWidget;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;

class LocationsMapPage extends Page
{
    protected static ?string $title = 'Peta Lokasi Koperasi';

    protected static ?string $slug = 'locations-map';

    /** Tampil tepat di bawah Dashboard (sort -2). */
    protected static ?int $navigationSort = -1;

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-map';
    }

    public static function getNavigationLabel(): string
    {
        return 'Peta Lokasi';
    }

    public function getTitle(): string
    {
        return 'Peta Lokasi Koperasi';
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(1)
                    ->schema(fn (): array => $this->getWidgetsSchemaComponents([
                        LocationsMapWidget::class,
                    ])),
            ]);
    }
}
