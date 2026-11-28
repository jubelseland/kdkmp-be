<?php

namespace App\Filament\Resources\ProgramAccounts\Widgets;

use App\Models\ProgramAccount;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;

class ProgramAccountStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        // Total rekening aktif (tidak cancelled)
        $totalAccounts = ProgramAccount::where('status', '!=', 'cancelled')->count();

        // Total target dana
        $totalTarget = (float) ProgramAccount::where('status', '!=', 'cancelled')->sum('target_amount');

        // Total balance terkumpul
        $totalBalance = (float) ProgramAccount::where('status', '!=', 'cancelled')->sum('balance');

        // Hitung progress rata-rata
        $avgProgress = 0;
        if ($totalTarget > 0) {
            $avgProgress = min(100, ($totalBalance / $totalTarget) * 100);
        }

        // Rekening per status
        $savingAccounts = ProgramAccount::where('status', 'saving')->count();
        $targetReachedAccounts = ProgramAccount::where('status', 'target_reached')->count();
        // $bookingAccounts = ProgramAccount::whereIn('status', ['booking_requested', 'booking_processed', 'booking_completed'])->count();

        // // Rekening baru bulan ini
        // $newAccountsThisMonth = ProgramAccount::whereMonth('created_at', now()->month)
        //     ->whereYear('created_at', now()->year)
        //     ->where('status', '!=', 'cancelled')
        //     ->count();

        // Sisa target yang belum tercapai
        $remainingTarget = max(0, $totalTarget - $totalBalance);

        return [
            Stat::make('Total Rekening Aktif', Number::format($totalAccounts))
                ->description('Rekening yang aktif')
                ->descriptionIcon('heroicon-m-credit-card')
                ->color('primary')
                ->chart($this->getAccountsChart()),

            Stat::make('Sedang Menabung', Number::format($savingAccounts))
                ->description('Status: Menabung')
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning'),

            Stat::make('Target Tercapai', Number::format($targetReachedAccounts))
                ->description('Sudah mencapai target')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),

            Stat::make('Total Target Dana', Number::currency($totalTarget, 'IDR', 'id_ID'))
                ->description('Target dana semua rekening')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('info'),

            Stat::make('Total Balance Terkumpul', Number::currency($totalBalance, 'IDR', 'id_ID'))
                ->description(number_format($avgProgress, 1).'% dari target')
                ->descriptionIcon('heroicon-m-chart-bar')
                ->color('success'),

            Stat::make('Sisa Target', Number::currency($remainingTarget, 'IDR', 'id_ID'))
                ->description('Belum tercapai')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('warning'),

            // Stat::make('Proses Booking', Number::format($bookingAccounts))
            //     ->description('Booking diproses/selesai')
            //     ->descriptionIcon('heroicon-m-calendar')
            //     ->color('info'),

            // Stat::make('Rekening Baru Bulan Ini', Number::format($newAccountsThisMonth))
            //     ->description('Bulan ' . now()->format('F Y'))
            //     ->descriptionIcon('heroicon-m-plus-circle')
            //     ->color('success'),
        ];
    }

    protected function getAccountsChart(): array
    {
        // Get last 7 days of account creation data
        $chartData = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = now()->subDays($i);
            $count = ProgramAccount::whereDate('created_at', $date->toDateString())
                ->where('status', '!=', 'cancelled')
                ->count();
            $chartData[] = $count;
        }

        return $chartData;
    }
}
