<?php

namespace App\Filament\SuperadminUmum\Pages;

use App\Filament\SuperadminUmum\Widgets\TopLoanCooperativesChart;
use App\Filament\SuperadminUmum\Widgets\TopMarketplaceCooperativesChart;
use App\Filament\SuperadminUmum\Widgets\TopMembersCooperativesChart;
use App\Filament\SuperadminUmum\Widgets\TopPosCooperativesChart;
use App\Filament\SuperadminUmum\Widgets\TopSavingsCooperativesChart;
use App\Models\District;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ActiveCooperativesDashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static string $routePath = 'active-cooperatives';

    protected static ?string $title = 'Koperasi Teraktif';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = -3;

    public static function getNavigationLabel(): string
    {
        return 'Koperasi Teraktif';
    }

    public function getTitle(): string
    {
        return 'Koperasi Teraktif';
    }

    public function getHeading(): string
    {
        return 'Monitoring Koperasi Teraktif';
    }

    public function getSubheading(): ?string
    {
        return 'Top 10 koperasi berdasarkan anggota, simpanan, pinjaman, POS, dan marketplace. Default: seluruh wilayah.';
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        Select::make('district_id')
                            ->label('Kecamatan')
                            ->placeholder('Semua kecamatan (global)')
                            ->options(fn (): array => District::query()
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->native(false),
                    ])
                    ->columns(1)
                    ->columnSpanFull(),
            ]);
    }

    public function getWidgets(): array
    {
        return [
            TopMembersCooperativesChart::class,
            TopSavingsCooperativesChart::class,
            TopLoanCooperativesChart::class,
            TopPosCooperativesChart::class,
            TopMarketplaceCooperativesChart::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 2;
    }
}
