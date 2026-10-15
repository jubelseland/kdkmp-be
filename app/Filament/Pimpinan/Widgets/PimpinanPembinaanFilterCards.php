<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Enums\FollowUpDisplayStatus;
use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanPeriodFilters;
use App\Services\Pimpinan\PembinaanOverviewService;
use Filament\Widgets\Widget;
use Livewire\Attributes\Reactive;

class PimpinanPembinaanFilterCards extends Widget
{
    use ResolvesPimpinanPeriodFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.pimpinan.widgets.pembinaan-filter-cards';

    /**
     * @var array<string, mixed> | null
     */
    #[Reactive]
    public ?array $activeTableFilters = null;

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $summary = app(PembinaanOverviewService::class)->summary($this->resolvedPeriod());

        $activeStatus = $this->activeTableFilters['display_status'] ?? null;
        $activeAspect = $this->activeTableFilters['aspect'] ?? null;

        if (is_array($activeStatus)) {
            $activeStatus = $activeStatus['value'] ?? null;
        }

        if (is_array($activeAspect)) {
            $activeAspect = $activeAspect['value'] ?? null;
        }

        $allActive = blank($activeStatus) && blank($activeAspect);

        $statusCards = [
            [
                'key' => null,
                'action' => 'resetFindingFilters',
                'label' => 'KDKMP dengan temuan',
                'meaning' => 'Semua status',
                'count' => (int) ($summary['with_findings'] ?? 0),
                'footer' => number_format((int) ($summary['findings_total'] ?? 0), 0, ',', '.').' rekomendasi',
                'icon' => 'heroicon-o-building-office-2',
                'tone' => [
                    'bg' => 'bg-primary-50 dark:bg-primary-400/10',
                    'badge' => 'text-primary-700 dark:text-primary-400',
                    'value' => 'text-primary-700 dark:text-primary-300',
                    'icon' => 'text-primary-600 dark:text-primary-400',
                    'bar' => 'bg-primary-500',
                    'border' => 'border-primary-100 dark:border-primary-400/20',
                ],
                'active' => $allActive,
            ],
        ];

        foreach ([
            FollowUpDisplayStatus::Open,
            FollowUpDisplayStatus::Submitted,
            FollowUpDisplayStatus::Done,
            FollowUpDisplayStatus::Overdue,
        ] as $status) {
            $statusCards[] = [
                'key' => $status->value,
                'action' => 'filterByDisplayStatus',
                'label' => $status->label(),
                'meaning' => $status->meaning(),
                'count' => (int) ($summary[$status->value] ?? 0),
                'footer' => 'Rekomendasi dengan status ini',
                'icon' => $status->icon(),
                'tone' => $status->cardTone(),
                'active' => $activeStatus === $status->value,
            ];
        }

        $statusCards[] = [
            'key' => 'due_soon',
            'action' => 'filterByDisplayStatus',
            'label' => 'Jatuh tempo ≤ 14 hari',
            'meaning' => 'Segera jatuh tempo',
            'count' => (int) ($summary['due_soon'] ?? 0),
            'footer' => 'Masih dalam batas, tapi dekat',
            'icon' => 'heroicon-o-calendar-days',
            'tone' => [
                'bg' => 'bg-warning-50 dark:bg-warning-400/10',
                'badge' => 'text-warning-700 dark:text-warning-400',
                'value' => 'text-warning-700 dark:text-warning-300',
                'icon' => 'text-warning-600 dark:text-warning-400',
                'bar' => 'bg-warning-500',
                'border' => 'border-warning-100 dark:border-warning-400/20',
            ],
            'active' => $activeStatus === 'due_soon',
        ];

        return [
            'summary' => $summary,
            'statusCards' => $statusCards,
            'activeAspect' => $activeAspect,
        ];
    }

    public function filterByDisplayStatus(?string $status = null): void
    {
        $this->dispatch('pembinaan-filter-display-status', status: $status);
    }

    public function filterByAspect(?string $aspect = null): void
    {
        $this->dispatch('pembinaan-filter-aspect', aspect: $aspect);
    }

    public function resetFindingFilters(): void
    {
        $this->dispatch('pembinaan-reset-finding-filters');
    }
}
