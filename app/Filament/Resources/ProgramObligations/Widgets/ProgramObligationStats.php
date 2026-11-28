<?php

namespace App\Filament\Resources\ProgramObligations\Widgets;

use App\Models\ProgramObligation;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;

class ProgramObligationStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        // Total tagihan
        $totalObligations = ProgramObligation::count();

        // Tagihan per status
        $pendingObligations = ProgramObligation::where('status', 'pending')->count();
        $paidObligations = ProgramObligation::where('status', 'paid')->count();
        $overdueObligations = ProgramObligation::where('status', 'overdue')->count();

        // Total jumlah tagihan
        $totalObligatedAmount = (float) ProgramObligation::sum('obligated_amount');

        // Total yang sudah dibayar
        $totalPaidAmount = (float) ProgramObligation::sum('paid_amount');

        // Total sisa tagihan
        $totalRemainingAmount = (float) ProgramObligation::sum('remaining_amount');

        // Total tagihan terlambat
        $overdueAmount = (float) ProgramObligation::where('status', 'overdue')->sum('remaining_amount');

        // Tagihan jatuh tempo hari ini
        $dueToday = ProgramObligation::whereDate('due_date', now()->toDateString())
            ->where('status', '!=', 'paid')
            ->count();

        // Tagihan jatuh tempo minggu ini
        $dueThisWeek = ProgramObligation::whereBetween('due_date', [
            now()->startOfWeek()->toDateString(),
            now()->endOfWeek()->toDateString(),
        ])
            ->where('status', '!=', 'paid')
            ->count();

        return [
            Stat::make('Total Tagihan', Number::format($totalObligations))
                ->description('Semua tagihan bulanan')
                ->descriptionIcon('heroicon-m-calendar-days')
                ->color('primary')
                ->chart($this->getObligationsChart()),

            Stat::make('Belum Dibayar', Number::format($pendingObligations))
                ->description('Tagihan yang belum dibayar')
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning'),

            Stat::make('Lunas', Number::format($paidObligations))
                ->description('Tagihan yang sudah dibayar')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),

            Stat::make('Terlambat', Number::format($overdueObligations))
                ->description('Tagihan yang terlambat')
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color('danger'),

            Stat::make('Total Tagihan', 'Rp '.Number::format($totalObligatedAmount, 0))
                ->description('Total semua tagihan')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('info'),

            Stat::make('Total Sisa Tagihan', 'Rp '.Number::format($totalRemainingAmount, 0))
                ->description('Belum dibayar')
                ->descriptionIcon('heroicon-m-arrow-trending-down')
                ->color('warning'),

            Stat::make('Jatuh Tempo Hari Ini', Number::format($dueToday))
                ->description('Harus dibayar hari ini')
                ->descriptionIcon('heroicon-m-calendar')
                ->color($dueToday > 0 ? 'danger' : 'success'),

            Stat::make('Jatuh Tempo Minggu Ini', Number::format($dueThisWeek))
                ->description('Jatuh tempo 7 hari ke depan')
                ->descriptionIcon('heroicon-m-clock')
                ->color($dueThisWeek > 0 ? 'warning' : 'gray'),
        ];
    }

    protected function getObligationsChart(): array
    {
        // Get last 7 days of obligation creation data
        $chartData = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = now()->subDays($i);
            $count = ProgramObligation::whereDate('created_at', $date->toDateString())->count();
            $chartData[] = $count;
        }

        return $chartData;
    }
}
