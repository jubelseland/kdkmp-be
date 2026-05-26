<?php

namespace App\Filament\Resources\CashFlowReports\Widgets;

use App\Services\FinancialReportService;
use Carbon\Carbon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;
use Illuminate\Support\Facades\Log;

class CashFlowStatsOverview extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = '5s';

    protected function getStats(): array
    {
        $cooperativeId = filament()->getTenant()?->id;

        if (!$cooperativeId) {
            return [
                Stat::make('Saldo Awal Kas', 'Rp 0')
                    ->description('Tidak ada data')
                    ->icon('heroicon-o-currency-dollar')
                    ->color('gray'),
                Stat::make('Saldo Akhir Kas', 'Rp 0')
                    ->description('Tidak ada data')
                    ->icon('heroicon-o-currency-dollar')
                    ->color('gray'),
                Stat::make('Arus Kas Bersih', 'Rp 0')
                    ->description('Tidak ada data')
                    ->icon('heroicon-o-arrow-trending-up')
                    ->color('gray'),
                Stat::make('Status', 'Tidak ada data')
                    ->description('Tidak ada data')
                    ->icon('heroicon-o-check-circle')
                    ->color('gray'),
            ];
        }

        // Ambil filter dari parent page - gunakan cara yang sama seperti getTableQuery()
        $startDateValue = null;
        $endDateValue = null;

        if (method_exists($this, 'getPage')) {
            $parentPage = $this->getPage();

            if ($parentPage && property_exists($parentPage, 'filters')) {
                // HasFiltersForm menyimpan filter di property 'filters'
                $filters = $parentPage->filters ?? [];
                $startDateValue = $filters['start_date'] ?? null;
                $endDateValue = $filters['end_date'] ?? null;
            }
        }

        // Fallback: coba dari pageFilters (untuk kompatibilitas)
        if (!$startDateValue) {
            $startDateValue = $this->pageFilters['start_date'] ?? null;
        }
        if (!$endDateValue) {
            $endDateValue = $this->pageFilters['end_date'] ?? null;
        }

        // Jika masih tidak ada, gunakan default value yang sama seperti di ListCashFlowReports
        // (start of month untuk start_date, today untuk end_date)
        if (!$startDateValue) {
            $startDateValue = Carbon::now()->startOfMonth();
        }
        if (!$endDateValue) {
            $endDateValue = Carbon::now();
        }

        // Parse start date - handle string, Carbon, or array
        if (is_array($startDateValue)) {
            $startDate = $startDateValue['start_date'] ?? $startDateValue ?? Carbon::now()->startOfMonth()->format('Y-m-d');
        } elseif ($startDateValue instanceof \Carbon\Carbon) {
            $startDate = $startDateValue->format('Y-m-d');
        } elseif (is_string($startDateValue)) {
            $startDate = Carbon::parse($startDateValue)->format('Y-m-d');
        } else {
            $startDate = Carbon::now()->startOfMonth()->format('Y-m-d');
        }

        // Parse end date - handle string, Carbon, or array
        if (is_array($endDateValue)) {
            $endDate = $endDateValue['end_date'] ?? $endDateValue ?? Carbon::now()->format('Y-m-d');
        } elseif ($endDateValue instanceof \Carbon\Carbon) {
            $endDate = $endDateValue->format('Y-m-d');
        } elseif (is_string($endDateValue)) {
            $endDate = Carbon::parse($endDateValue)->format('Y-m-d');
        } else {
            $endDate = Carbon::now()->format('Y-m-d');
        }

        // Get cash flow data
        $service = new FinancialReportService();
        $cashFlow = $service->getCashFlowStatement($cooperativeId, $startDate, $endDate);

        $beginningCash = $cashFlow['beginning_cash_balance'] ?? 0;
        $endingCash = $cashFlow['ending_cash_balance'] ?? 0;
        $netCashFlow = $cashFlow['net_cash_flow'] ?? 0;
        $totalOperating = $cashFlow['operating_activities']['total'] ?? 0;
        $totalInvesting = $cashFlow['investing_activities']['total'] ?? 0;
        $totalFinancing = $cashFlow['financing_activities']['total'] ?? 0;
        $isBalanced = $cashFlow['is_balanced'] ?? false;

        return [
            Stat::make('Saldo Awal Kas', 'Rp ' . Number::format($beginningCash, locale: 'id'))
                ->description('Saldo Kas + Bank awal periode')
                ->descriptionIcon('heroicon-o-arrow-trending-up')
                ->icon('heroicon-o-currency-dollar')
                ->color('info')
                ->chart([7, 3, 4, 5, 6, 3, 5]),

            Stat::make('Arus Kas Operasional', 'Rp ' . Number::format($totalOperating, locale: 'id'))
                ->description('Aktivitas operasional')
                ->descriptionIcon('heroicon-o-arrow-trending-up')
                ->icon('heroicon-o-briefcase')
                ->color($totalOperating >= 0 ? 'success' : 'danger')
                ->chart([3, 2, 4, 3, 5, 4, 6]),

            Stat::make('Arus Kas Bersih', 'Rp ' . Number::format($netCashFlow, locale: 'id'))
                ->description('Total perubahan kas')
                ->descriptionIcon($netCashFlow >= 0 ? 'heroicon-o-arrow-trending-up' : 'heroicon-o-arrow-trending-down')
                ->icon('heroicon-o-arrow-trending-up')
                ->color($netCashFlow >= 0 ? 'success' : 'danger'),

            Stat::make('Saldo Akhir Kas', 'Rp ' . Number::format($endingCash, locale: 'id'))
                ->description($isBalanced ? 'Sesuai dengan Balance Sheet' : 'Perlu validasi')
                ->descriptionIcon($isBalanced ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle')
                ->icon('heroicon-o-currency-dollar')
                ->color($isBalanced ? 'success' : 'warning'),
        ];
    }
}
