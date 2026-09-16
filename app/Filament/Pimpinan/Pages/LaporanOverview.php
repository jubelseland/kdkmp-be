<?php

namespace App\Filament\Pimpinan\Pages;

use App\Filament\Pimpinan\Widgets\PimpinanConditionChart;
use App\Filament\Pimpinan\Widgets\PimpinanConditionStats;
use App\Filament\Pimpinan\Widgets\PimpinanLaporanDistricts;
use App\Filament\Pimpinan\Widgets\PimpinanLaporanMvpStats;
use App\Filament\Pimpinan\Widgets\PimpinanLaporanPembinaanStats;
use App\Filament\Pimpinan\Widgets\PimpinanLaporanPriorities;
use App\Filament\Pimpinan\Widgets\PimpinanLaporanSummaryStats;
use App\Filament\Pimpinan\Widgets\PimpinanLaporanTrendStats;
use App\Filament\Pimpinan\Widgets\PimpinanMonitoringTrendChart;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Pimpinan\KdkmpOverviewService;
use App\Services\Pimpinan\LaporanRingkasService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Support\Facades\Auth;

class LaporanOverview extends Page implements HasActions
{
    use HasFiltersForm;
    use InteractsWithActions;

    protected static ?string $title = 'Laporan Ringkas';

    protected static ?string $navigationLabel = 'Laporan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'laporan';

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && ($user->can('ViewAny:CooperativeMonitoring') || $user->can('ViewAny:Cooperative'));
    }

    public function mount(): void
    {
        $this->filters ??= [];

        if (! filled($this->filters['reporting_period_id'] ?? null)) {
            $this->filters['reporting_period_id'] = ReportingPeriod::resolveDefault()?->id;
            $this->getFiltersForm()->fill($this->filters);
        }
    }

    public function getHeading(): string
    {
        return 'Laporan Ringkas Kinerja KDKMP';
    }

    public function getSubheading(): ?string
    {
        return 'Pilih periode dan kecamatan, baca ringkasan utama, lalu buka bagian detail bila perlu. Unduh Excel dari tombol di atas.';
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
            Action::make('exportExcel')
                ->label('Unduh Excel laporan')
                ->icon(Heroicon::OutlinedDocumentArrowUp)
                ->color('success')
                ->action(function (): mixed {
                    $periodId = $this->filters['reporting_period_id'] ?? null;
                    $districtId = $this->filters['district_id'] ?? null;

                    $period = filled($periodId)
                        ? ReportingPeriod::query()->find((int) $periodId)
                        : null;

                    return app(LaporanRingkasService::class)->downloadExcel(
                        $period,
                        filled($districtId) ? (int) $districtId : null,
                    );
                }),
        ];
    }

    /**
     * Widget yang selalu tampil di viewport pertama.
     *
     * @return array<class-string<Widget> | WidgetConfiguration>
     */
    public function getPrimaryWidgets(): array
    {
        return [
            PimpinanLaporanSummaryStats::class,
            PimpinanConditionStats::class,
            PimpinanConditionChart::make([
                'columnSpan' => 'full',
            ]),
            PimpinanLaporanPriorities::class,
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getFiltersFormContentComponent(),
                Section::make('Ringkasan utama')
                    ->description('Angka penting, pemetaan kondisi, dan daftar KDKMP yang perlu ditindaklanjuti.')
                    ->schema(fn (): array => $this->getWidgetsSchemaComponents($this->getPrimaryWidgets()))
                    ->columns(1)
                    ->columnSpanFull(),
                Section::make('Pembinaan & penilaian kinerja')
                    ->description('Status tindak lanjut dan hasil penilaian 6 indikator.')
                    ->schema(fn (): array => $this->getWidgetsSchemaComponents([
                        PimpinanLaporanPembinaanStats::class,
                        PimpinanLaporanMvpStats::class,
                    ]))
                    ->collapsible()
                    ->collapsed()
                    ->persistCollapsed()
                    ->id('laporan-pembinaan-mvp')
                    ->columnSpanFull(),
                Section::make('Tren antar periode')
                    ->description('Perbandingan dengan triwulan sebelumnya. Membutuhkan data rekaman triwulan.')
                    ->schema(fn (): array => $this->getWidgetsSchemaComponents([
                        PimpinanLaporanTrendStats::class,
                        PimpinanMonitoringTrendChart::class,
                    ]))
                    ->collapsible()
                    ->collapsed()
                    ->persistCollapsed()
                    ->id('laporan-tren')
                    ->columnSpanFull(),
                Section::make('Sebaran kecamatan')
                    ->description('Rincian kondisi KDKMP per kecamatan.')
                    ->schema(fn (): array => $this->getWidgetsSchemaComponents([
                        PimpinanLaporanDistricts::class,
                    ]))
                    ->collapsible()
                    ->collapsed()
                    ->persistCollapsed()
                    ->id('laporan-kecamatan')
                    ->columnSpanFull(),
            ]);
    }

    public function getFiltersFormContentComponent(): Component
    {
        return EmbeddedSchema::make('filtersForm');
    }
}
