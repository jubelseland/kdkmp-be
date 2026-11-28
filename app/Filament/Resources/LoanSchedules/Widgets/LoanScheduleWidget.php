<?php

namespace App\Filament\Resources\LoanSchedules\Widgets;

use App\Models\LoanSchedule;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class LoanScheduleWidget extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $totalSchedules = LoanSchedule::count();
        $pendingSchedules = LoanSchedule::pending()->count();
        $paidSchedules = LoanSchedule::paid()->count();
        $overdueSchedules = LoanSchedule::overdue()->count();

        $totalAmount = LoanSchedule::sum('total_amount');
        $paidAmount = LoanSchedule::sum('paid_amount');
        $remainingAmount = $totalAmount - $paidAmount;

        $overdueAmount = LoanSchedule::overdue()->sum('remaining_amount');

        return [
            Stat::make('Total Angsuran', $totalSchedules)
                ->description('Semua jadwal angsuran')
                ->descriptionIcon('heroicon-m-calendar-days')
                ->color('primary')
                ->chart($this->getScheduleChart()),

            Stat::make('Belum Lunas', $pendingSchedules)
                ->description('Angsuran yang belum dibayar')
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning'),

            Stat::make('Sudah Lunas', $paidSchedules)
                ->description('Angsuran yang sudah dibayar')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),

            Stat::make('Terlambat', $overdueSchedules)
                ->description('Angsuran yang terlambat')
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color('danger'),

            Stat::make('Total Sisa', 'Rp '.number_format($remainingAmount, 0, ',', '.'))
                ->description('Total sisa pembayaran')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('info'),

            Stat::make('Denda Terlambat', 'Rp '.number_format($overdueAmount, 0, ',', '.'))
                ->description('Total denda angsuran terlambat')
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color('danger'),
        ];
    }

    protected function getScheduleChart(): array
    {
        // Get last 7 days of schedule data
        $chartData = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = now()->subDays($i);
            $count = LoanSchedule::whereDate('created_at', $date->toDateString())->count();
            $chartData[] = $count;
        }

        return $chartData;
    }
}
