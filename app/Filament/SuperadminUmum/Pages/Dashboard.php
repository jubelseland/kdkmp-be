<?php

namespace App\Filament\SuperadminUmum\Pages;

use App\Filament\SuperadminUmum\Widgets\PlatformStatsOverview;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?int $navigationSort = -4;

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-squares-2x2';
    }

    public static function getNavigationLabel(): string
    {
        return 'Dashboard';
    }

    public function getTitle(): string
    {
        return 'Dashboard Koperasi Eksisting';
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        Select::make('period')
                            ->label('Periode')
                            ->placeholder('Pilih periode')
                            ->options([
                                'this_month' => 'Bulan Ini',
                                'last_month' => 'Bulan Lalu',
                                'this_year' => 'Tahun Ini',
                                'last_year' => 'Tahun Lalu',
                                'last_3_months' => '3 Bulan Terakhir',
                                'last_6_months' => '6 Bulan Terakhir',
                                'last_12_months' => '12 Bulan Terakhir',
                            ])
                            ->native(false),
                        DatePicker::make('startDate')
                            ->label('Tanggal Mulai')
                            ->maxDate(fn (Get $get) => $get('endDate') ?: now()),
                        DatePicker::make('endDate')
                            ->label('Tanggal Akhir')
                            ->minDate(fn (Get $get) => $get('startDate') ?: now())
                            ->maxDate(now()),
                    ])
                    ->columns(3)
                    ->columnSpanFull(),
            ]);
    }

    public function getWidgets(): array
    {
        return [
            PlatformStatsOverview::class,
        ];
    }
}
