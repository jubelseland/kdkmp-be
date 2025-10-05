<?php

namespace App\Filament\Widgets;

use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingWithdrawal;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Builder;

class StatsOverview extends StatsOverviewWidget
{
    use InteractsWithPageFilters;
    protected function getStats(): array
    {
        // Filament tenancy akan otomatis handle filtering

        // Ambil filter dari form
        $startDate = $this->pageFilters['startDate'] ?? null;
        $endDate = $this->pageFilters['endDate'] ?? null;
        $period = $this->pageFilters['period'] ?? null;

        // Jika ada periode yang dipilih, set startDate dan endDate berdasarkan periode
        if ($period) {
            $dateRange = $this->getDateRangeFromPeriod($period);
            $startDate = $dateRange['start'];
            $endDate = $dateRange['end'];
        }

        // Total Anggota (Filament tenancy otomatis filter cooperative_id)
        $totalMembersQuery = Member::query();
        if ($startDate) {
            $totalMembersQuery->whereDate('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $totalMembersQuery->whereDate('created_at', '<=', $endDate);
        }
        $totalMembers = $totalMembersQuery->count();

        // Anggota baru dalam periode yang dipilih
        $newMembersInPeriod = Member::query();
        if ($startDate) {
            $newMembersInPeriod->whereDate('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $newMembersInPeriod->whereDate('created_at', '<=', $endDate);
        }
        $newMembersInPeriod = $newMembersInPeriod->count();

        // Total Tabungan (Filament tenancy otomatis filter cooperative_id)
        $totalSavingsQuery = SavingAccount::query();
        if ($startDate) {
            $totalSavingsQuery->whereDate('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $totalSavingsQuery->whereDate('created_at', '<=', $endDate);
        }
        $totalSavings = $totalSavingsQuery->sum('balance') ?? 0;
        $totalSavingsFormatted = 'Rp ' . number_format($totalSavings, 0, ',', '.');

        // Transaksi dalam periode yang dipilih
        $transactionsQuery = SavingTransaction::query();
        if ($startDate) {
            $transactionsQuery->whereDate('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $transactionsQuery->whereDate('created_at', '<=', $endDate);
        }
        $transactionsInPeriod = $transactionsQuery->count();

        // Transaksi bulan lalu untuk perbandingan
        $transactionsLastMonth = SavingTransaction::query()
            ->whereMonth('created_at', now()->subMonth()->month)->count();

        $transactionGrowth = $transactionsLastMonth > 0 ?
            round((($transactionsInPeriod - $transactionsLastMonth) / $transactionsLastMonth) * 100, 1) : 0;

        // Total Penarikan dalam periode yang dipilih
        $withdrawalsQuery = SavingWithdrawal::query();
        if ($startDate) {
            $withdrawalsQuery->whereDate('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $withdrawalsQuery->whereDate('created_at', '<=', $endDate);
        }
        $withdrawalsInPeriod = $withdrawalsQuery->sum('amount') ?? 0;
        $withdrawalsFormatted = 'Rp ' . number_format($withdrawalsInPeriod, 0, ',', '.');

        // Rata-rata Saldo per Anggota
        $averageBalance = $totalMembers > 0 ? $totalSavings / $totalMembers : 0;
        $averageBalanceFormatted = 'Rp ' . number_format($averageBalance, 0, ',', '.');

        return [
            Stat::make('Total Anggota', $totalMembers)
                ->description($newMembersInPeriod . ' anggota baru dalam periode')
                ->descriptionIcon('heroicon-m-user-plus')
                ->color('success'),

            Stat::make('Total Tabungan', $totalSavingsFormatted)
                ->description('Saldo keseluruhan koperasi')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('primary'),

            Stat::make('Transaksi dalam Periode', $transactionsInPeriod)
                ->description($transactionGrowth >= 0 ? '+' . $transactionGrowth . '% dari bulan lalu' : $transactionGrowth . '% dari bulan lalu')
                ->descriptionIcon($transactionGrowth >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
                ->color($transactionGrowth >= 0 ? 'success' : 'danger'),

            Stat::make('Penarikan dalam Periode', $withdrawalsFormatted)
                ->description('Total penarikan dalam periode')
                ->descriptionIcon('heroicon-m-arrow-down-tray')
                ->color('warning'),

            Stat::make('Rata-rata Saldo', $averageBalanceFormatted)
                ->description('Per anggota')
                ->descriptionIcon('heroicon-m-calculator')
                ->color('info'),
        ];
    }

    private function getDateRangeFromPeriod($period): array
    {
        $now = now();

        return match ($period) {
            'this_month' => [
                'start' => $now->startOfMonth()->format('Y-m-d'),
                'end' => $now->endOfMonth()->format('Y-m-d')
            ],
            'last_month' => [
                'start' => $now->subMonth()->startOfMonth()->format('Y-m-d'),
                'end' => $now->subMonth()->endOfMonth()->format('Y-m-d')
            ],
            'this_year' => [
                'start' => $now->startOfYear()->format('Y-m-d'),
                'end' => $now->endOfYear()->format('Y-m-d')
            ],
            'last_year' => [
                'start' => $now->subYear()->startOfYear()->format('Y-m-d'),
                'end' => $now->subYear()->endOfYear()->format('Y-m-d')
            ],
            'last_3_months' => [
                'start' => $now->subMonths(3)->startOfMonth()->format('Y-m-d'),
                'end' => $now->endOfMonth()->format('Y-m-d')
            ],
            'last_6_months' => [
                'start' => $now->subMonths(6)->startOfMonth()->format('Y-m-d'),
                'end' => $now->endOfMonth()->format('Y-m-d')
            ],
            'last_12_months' => [
                'start' => $now->subMonths(12)->startOfMonth()->format('Y-m-d'),
                'end' => $now->endOfMonth()->format('Y-m-d')
            ],
            default => [
                'start' => null,
                'end' => null
            ]
        };
    }
}
