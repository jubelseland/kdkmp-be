<?php

namespace App\Filament\Pimpinan\Pages;

use App\Filament\Pimpinan\Widgets\PimpinanKkpkkCategoryChart;
use App\Filament\Pimpinan\Widgets\PimpinanKkpkkCategoryStats;
use App\Filament\Pimpinan\Widgets\PimpinanKkpkkInfo;
use App\Filament\Pimpinan\Widgets\PimpinanKkpkkMvpStats;
use App\Models\ReportingPeriod;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

class KkpkkOverview extends Page implements HasActions
{
    use InteractsWithActions;

    protected string $view = 'filament.pimpinan.pages.kkpkk-overview';

    protected static ?string $title = 'Indikator Kinerja';

    protected static ?string $navigationLabel = 'KKPKK';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?int $navigationSort = -1;

    protected static ?string $slug = 'kkpkk';

    #[Url]
    public ?int $reporting_period_id = null;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && ($user->can('ViewAny:CooperativePerformanceAssessment') || $user->can('ViewAny:Cooperative'));
    }

    public function mount(): void
    {
        $this->reporting_period_id ??= ReportingPeriod::resolveDefault()?->id;
    }

    public function getHeading(): string
    {
        return 'Indikator Kinerja KDKMP';
    }

    public function getSubheading(): ?string
    {
        return 'Enam indikator kinerja yang dipakai saat ini. Penilaian lengkap KKPKK belum diaktifkan.';
    }

    /**
     * @return array<class-string | WidgetConfiguration>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            PimpinanKkpkkMvpStats::class,
            PimpinanKkpkkCategoryStats::class,
            PimpinanKkpkkCategoryChart::class,
            PimpinanKkpkkInfo::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    /**
     * @return array<string, mixed>
     */
    public function getWidgetData(): array
    {
        return [
            'reportingPeriodId' => $this->reporting_period_id,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('selectPeriod')
                ->label(fn (): string => $this->resolvePeriod()?->label() ?? 'Semua periode')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->button()
                ->outlined()
                ->color('gray')
                ->form([
                    Select::make('reporting_period_id')
                        ->label('Periode (Triwulan)')
                        ->placeholder('Semua periode')
                        ->options(fn (): array => ReportingPeriod::optionsForSelect())
                        ->default($this->reporting_period_id)
                        ->searchable()
                        ->native(false),
                ])
                ->action(function (array $data): void {
                    $this->reporting_period_id = filled($data['reporting_period_id'] ?? null)
                        ? (int) $data['reporting_period_id']
                        : null;
                }),
        ];
    }

    private function resolvePeriod(): ?ReportingPeriod
    {
        if ($this->reporting_period_id === null) {
            return null;
        }

        return ReportingPeriod::query()->find($this->reporting_period_id);
    }
}
