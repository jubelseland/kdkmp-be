<?php

namespace App\Filament\Pimpinan\Pages;

use App\Filament\Pimpinan\Widgets\PimpinanAlerts;
use App\Filament\Pimpinan\Widgets\PimpinanConditionChart;
use App\Filament\Pimpinan\Widgets\PimpinanConditionStats;
use App\Filament\Pimpinan\Widgets\PimpinanKdkmpStats;
use App\Filament\Pimpinan\Widgets\PimpinanOverview;
use App\Filament\Pimpinan\Widgets\PimpinanSystemUsageChart;
use App\Models\ReportingPeriod;
use App\Services\Pimpinan\DistrictConditionReportService;
use App\Services\Pimpinan\KdkmpOverviewService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?int $navigationSort = -4;

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-chart-bar';
    }

    public static function getNavigationLabel(): string
    {
        return 'Ringkasan';
    }

    public function getTitle(): string
    {
        return 'Kondisi Koperasi Merah Putih';
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        Select::make('reporting_period_id')
                            ->label('Periode (Triwulan)')
                            ->placeholder('Semua periode (data live)')
                            ->options(fn (): array => ReportingPeriod::optionsForSelect())
                            ->default(fn (): ?int => ReportingPeriod::resolveDefault()?->id)
                            ->searchable()
                            ->native(false),
                        Select::make('district_id')
                            ->label('Kecamatan')
                            ->placeholder('Semua kecamatan')
                            ->options(fn (): array => app(KdkmpOverviewService::class)
                                ->perDistrict()
                                ->pluck('district', 'district_id')
                                ->all())
                            ->searchable()
                            ->native(false),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportDistrictCondition')
                ->label('Ekspor Excel kecamatan')
                ->icon(Heroicon::OutlinedDocumentArrowUp)
                ->color('success')
                ->action(function (): mixed {
                    $periodId = $this->filters['reporting_period_id'] ?? null;
                    $districtId = $this->filters['district_id'] ?? null;

                    $period = filled($periodId)
                        ? ReportingPeriod::query()->find((int) $periodId)
                        : null;

                    return app(DistrictConditionReportService::class)->downloadExcel(
                        $period,
                        filled($districtId) ? (int) $districtId : null,
                    );
                }),
        ];
    }

    public function getWidgets(): array
    {
        return [
            PimpinanKdkmpStats::class,
            PimpinanAlerts::class,
            PimpinanConditionStats::class,
            PimpinanConditionChart::class,
            PimpinanSystemUsageChart::class,
            PimpinanOverview::class,
        ];
    }

    /**
     * @return int | array<string, ?int>
     */
    public function getColumns(): int|array
    {
        return [
            'md' => 2,
            'xl' => 2,
        ];
    }
}
