<?php

namespace App\Filament\Resources\TrialBalanceReports\Widgets;

use App\Services\FinancialReportService;
use Carbon\Carbon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class TrialBalanceReport extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;
    use InteractsWithPageFilters;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $cooperativeId = filament()->getTenant()?->id;

        if (! $cooperativeId) {
            return [
                Stat::make('Total Debit', 'Rp 0')
                    ->description('Tidak ada data')
                    ->icon('heroicon-o-currency-dollar')
                    ->color('gray'),
                Stat::make('Total Kredit', 'Rp 0')
                    ->description('Tidak ada data')
                    ->icon('heroicon-o-currency-dollar')
                    ->color('gray'),
                Stat::make('Selisih', 'Rp 0')
                    ->description('Tidak ada data')
                    ->icon('heroicon-o-scale')
                    ->color('gray'),
                Stat::make('Status', 'Tidak ada data')
                    ->description('Tidak ada data')
                    ->icon('heroicon-o-check-circle')
                    ->color('gray'),
            ];
        }

        // Ambil filter dari parent page menggunakan InteractsWithPageFilters
        // Coba akses dari pageFilters terlebih dahulu
        $endDateValue = $this->pageFilters['report_date'] ?? $this->pageFilters['date_range']['end_date'] ?? null;

        // Jika tidak ada di pageFilters, coba akses dari parent page
        if (! $endDateValue && method_exists($this, 'getPage')) {
            $parentPage = $this->getPage();
            if ($parentPage && property_exists($parentPage, 'tableFilters')) {
                $tableFilters = $parentPage->tableFilters ?? [];

                // Try to get from table filter (date_range) first
                $endDateValue = $tableFilters['date_range']['end_date'] ?? null;

                // If not found, try from old report_date filter
                if (! $endDateValue) {
                    $reportDateValue = $tableFilters['report_date']['report_date'] ?? $tableFilters['report_date'] ?? null;
                    if ($reportDateValue) {
                        if (is_array($reportDateValue)) {
                            $endDateValue = $reportDateValue['report_date'] ?? $reportDateValue;
                        } else {
                            $endDateValue = $reportDateValue;
                        }
                    }
                }

                // If still not found, try from filtersForm
                if (! $endDateValue) {
                    $endDateValue = $tableFilters['report_date'] ?? null;
                }
            }
        }

        // Parse date - handle string, Carbon, or array
        if (is_array($endDateValue)) {
            $reportDate = $endDateValue['end_date'] ?? $endDateValue['report_date'] ?? $endDateValue ?? Carbon::now()->format('Y-m-d');
        } elseif ($endDateValue instanceof Carbon) {
            $reportDate = $endDateValue->format('Y-m-d');
        } elseif (is_string($endDateValue)) {
            $reportDate = Carbon::parse($endDateValue)->format('Y-m-d');
        } else {
            $reportDate = Carbon::now()->format('Y-m-d');
        }

        // Get trial balance data
        $service = new FinancialReportService;
        $trialBalance = $service->getTrialBalance($cooperativeId, $reportDate);

        $totalDebit = $trialBalance['total_debit'] ?? 0;
        $totalCredit = $trialBalance['total_credit'] ?? 0;
        $isBalanced = $trialBalance['is_balanced'] ?? false;
        $difference = abs($totalDebit - $totalCredit);

        return [
            Stat::make('Total Debit', 'Rp '.Number::format($totalDebit, locale: 'id'))
                ->description('Total saldo debit')
                ->descriptionIcon('heroicon-o-arrow-trending-up')
                ->icon('heroicon-o-currency-dollar')
                ->color('success')
                ->chart([7, 3, 4, 5, 6, 3, 5]),

            Stat::make('Total Kredit', 'Rp '.Number::format($totalCredit, locale: 'id'))
                ->description('Total saldo kredit')
                ->descriptionIcon('heroicon-o-arrow-trending-down')
                ->icon('heroicon-o-currency-dollar')
                ->color('info')
                ->chart([3, 2, 4, 3, 5, 4, 6]),

            Stat::make('Selisih', 'Rp '.Number::format($difference, locale: 'id'))
                ->description($isBalanced ? 'Neraca seimbang' : 'Neraca tidak seimbang')
                ->descriptionIcon($isBalanced ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle')
                ->icon('heroicon-o-scale')
                ->color($isBalanced ? 'success' : 'danger'),

            Stat::make('Status', $isBalanced ? 'Seimbang' : 'Tidak Seimbang')
                ->description($isBalanced ? 'Debit = Kredit' : 'Perlu penyesuaian')
                ->descriptionIcon($isBalanced ? 'heroicon-o-check-circle' : 'heroicon-o-x-circle')
                ->icon($isBalanced ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle')
                ->color($isBalanced ? 'success' : 'warning'),
        ];
    }
}
