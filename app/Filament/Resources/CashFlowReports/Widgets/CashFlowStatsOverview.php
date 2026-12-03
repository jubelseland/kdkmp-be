<?php

namespace App\Filament\Resources\CashFlowReports\Widgets;

use App\Models\Cooperative;
use App\Services\FinancialReportService;
use Carbon\Carbon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Number;
use Livewire\Attributes\On;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;
use Throwable;

class CashFlowStatsOverview extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;

    protected ?string $pollingInterval = null;

    public ?string $filterStartDate = null;

    public ?string $filterEndDate = null;

    #[On('cash-flow-period-updated')]
    public function syncPeriodFromPage(string $filterStartDate, string $filterEndDate): void
    {
        $this->filterStartDate = $filterStartDate;
        $this->filterEndDate = $filterEndDate;
    }

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $cooperativeId = $this->resolveCooperativeId();

        if (! $cooperativeId) {
            return $this->emptyStats('Tenant koperasi tidak ditemukan');
        }

        [$startDate, $endDate] = $this->resolvePeriodDates();

        try {
            // Ringkasan saja; rincian per transaksi tidak dibutuhkan kartu statistik.
            $cashFlow = app(FinancialReportService::class)->getCashFlowSummary(
                $cooperativeId,
                $startDate,
                $endDate
            );
        } catch (Throwable) {
            return $this->emptyStats('Belum ada akun Kas/Bank aktif (Kas / Setara Kas)');
        }

        $beginningCash = (float) ($cashFlow['beginning_cash_balance'] ?? 0);
        $endingCash = (float) ($cashFlow['ending_cash_balance'] ?? 0);
        $netCashFlow = (float) ($cashFlow['net_cash_flow'] ?? 0);
        $totalOperating = (float) ($cashFlow['operating_total'] ?? 0);
        $isBalanced = (bool) ($cashFlow['is_balanced'] ?? false);

        $periodLabel = Carbon::parse($startDate)->format('d/m/Y')
            .' – '
            .Carbon::parse($endDate)->format('d/m/Y');

        return [
            Stat::make('Saldo Awal Kas', 'Rp '.Number::format($beginningCash, locale: 'id'))
                ->description("Semua rekening setara kas · {$periodLabel}")
                ->descriptionIcon('heroicon-o-calendar')
                ->icon('heroicon-o-banknotes')
                ->color('info'),

            Stat::make('Arus Kas Operasional', 'Rp '.Number::format($totalOperating, locale: 'id'))
                ->description('Aktivitas operasional periode ini')
                ->descriptionIcon('heroicon-o-briefcase')
                ->icon('heroicon-o-briefcase')
                ->color($totalOperating >= 0 ? 'success' : 'danger'),

            Stat::make('Arus Kas Bersih', 'Rp '.Number::format($netCashFlow, locale: 'id'))
                ->description('Perubahan kas & setara kas')
                ->descriptionIcon($netCashFlow >= 0 ? 'heroicon-o-arrow-trending-up' : 'heroicon-o-arrow-trending-down')
                ->icon('heroicon-o-arrow-path')
                ->color($netCashFlow >= 0 ? 'success' : 'danger'),

            Stat::make('Saldo Akhir Kas', 'Rp '.Number::format($endingCash, locale: 'id'))
                ->description($isBalanced ? 'Selaras dengan buku besar' : 'Perlu validasi saldo')
                ->descriptionIcon($isBalanced ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle')
                ->icon('heroicon-o-currency-dollar')
                ->color($isBalanced ? 'success' : 'warning'),
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function resolvePeriodDates(): array
    {
        if (filled($this->filterStartDate) && filled($this->filterEndDate)) {
            return [
                Carbon::parse($this->filterStartDate)->format('Y-m-d'),
                Carbon::parse($this->filterEndDate)->format('Y-m-d'),
            ];
        }

        return [
            Carbon::now()->startOfYear()->format('Y-m-d'),
            Carbon::now()->format('Y-m-d'),
        ];
    }

    protected function resolveCooperativeId(): ?int
    {
        $tenantId = filament()->getTenant()?->getKey();
        if (is_numeric($tenantId)) {
            return (int) $tenantId;
        }

        $userCooperativeId = Auth::user()?->cooperative_id;
        if (is_numeric($userCooperativeId)) {
            return (int) $userCooperativeId;
        }

        $tenantSlug = request()->route('tenant') ?? request()->segment(2);
        if (is_string($tenantSlug) && $tenantSlug !== '') {
            $cooperativeId = Cooperative::query()
                ->where('slug', $tenantSlug)
                ->value('id');

            if (is_numeric($cooperativeId)) {
                return (int) $cooperativeId;
            }
        }

        return null;
    }

    /**
     * @return array<int, Stat>
     */
    protected function emptyStats(string $reason): array
    {
        return [
            Stat::make('Saldo Awal Kas', '—')
                ->description($reason)
                ->icon('heroicon-o-banknotes')
                ->color('gray'),
            Stat::make('Arus Kas Operasional', '—')
                ->description($reason)
                ->icon('heroicon-o-briefcase')
                ->color('gray'),
            Stat::make('Arus Kas Bersih', '—')
                ->description($reason)
                ->icon('heroicon-o-arrow-path')
                ->color('gray'),
            Stat::make('Saldo Akhir Kas', '—')
                ->description($reason)
                ->icon('heroicon-o-currency-dollar')
                ->color('gray'),
        ];
    }
}
