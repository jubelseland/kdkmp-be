<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Filament\Pimpinan\Pages\KkpkkOverview;
use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanDashboardFilters;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\MonitoringResource;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Services\Pimpinan\KkpkkOverviewService;
use App\Services\Pimpinan\LaporanRingkasService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Enums\Width;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;
use Illuminate\Contracts\View\View;

/**
 * Antrian KDKMP Prioritas / Perlu Pembinaan. Klik baris = panel penilaian 6 indikator kinerja.
 */
class PimpinanLaporanPriorities extends Widget implements HasActions, HasSchemas
{
    use InteractsWithActions;

    // Widget ini membaca $pageFilters langsung, jadi __get untuk alias lama $filters tidak diperlukan.
    use InteractsWithPageFilters, InteractsWithSchemas {
        InteractsWithSchemas::__get insteadof InteractsWithPageFilters;
    }
    use ResolvesPimpinanDashboardFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 7;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.pimpinan.widgets.laporan-priorities';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'priorities' => $this->priorities(),
        ];
    }

    public function viewAssessmentAction(): Action
    {
        return Action::make('viewAssessment')
            ->slideOver()
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading(fn (array $arguments): string => $this->cooperative($arguments)?->name ?? 'KDKMP')
            ->modalDescription('Penilaian 6 indikator kinerja dan alasan masuk antrian prioritas.')
            ->modalContent(fn (array $arguments): View => $this->assessmentView($arguments))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup');
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function assessmentView(array $arguments): View
    {
        $cooperative = $this->cooperative($arguments);
        $period = $this->dashboardPeriod();

        if ($cooperative === null) {
            return view('filament.pimpinan.widgets.partials.priority-assessment', ['cooperative' => null]);
        }

        $priority = collect($this->priorities())->firstWhere('id', $cooperative->id);
        $monitoring = $period === null
            ? null
            : CooperativeMonitoring::query()
                ->where('cooperative_id', $cooperative->id)
                ->where('reporting_period_id', $period->id)
                ->first();

        return view('filament.pimpinan.widgets.partials.priority-assessment', [
            'cooperative' => $cooperative,
            'periodLabel' => $period?->label(),
            'classification' => $priority['classification'] ?? null,
            'reasons' => $priority['reasons'] ?? [],
            'assessment' => app(KkpkkOverviewService::class)->cooperativeAssessmentDetail($cooperative->id, $period),
            'links' => array_filter([
                'Profil KDKMP' => CooperativeResource::getUrl('view', ['record' => $cooperative]),
                'Detail monitoring' => $monitoring === null
                    ? null
                    : MonitoringResource::getUrl('view', ['cooperative' => $cooperative, 'record' => $monitoring]),
                'Buka di KKPKK' => KkpkkOverview::getUrl(['filters' => array_filter([
                    'reporting_period_id' => $period?->id,
                    'cooperative_id' => $cooperative->id,
                ])]),
            ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function cooperative(array $arguments): ?Cooperative
    {
        $cooperativeId = $arguments['cooperative'] ?? null;

        return filled($cooperativeId)
            ? Cooperative::query()->kdkmp()->find((int) $cooperativeId)
            : null;
    }

    /**
     * @return list<array{id: int, name: string, district: string, classification: string, reasons: list<string>}>
     */
    private function priorities(): array
    {
        return app(LaporanRingkasService::class)->build(
            $this->dashboardPeriod(),
            $this->dashboardDistrictId(),
        )['priorities'];
    }
}
