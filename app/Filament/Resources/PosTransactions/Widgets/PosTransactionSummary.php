<?php

namespace App\Filament\Resources\PosTransactions\Widgets;

use App\Models\PosTransaction;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class PosTransactionSummary extends BaseWidget
{
    use HasSkeletonPlaceholder;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $cooperativeId = Filament::getTenant()?->id;

        $baseQuery = PosTransaction::query()
            ->when($cooperativeId, fn ($query) => $query->where('cooperative_id', $cooperativeId));

        $totalTransactions = (clone $baseQuery)->count();
        $completedTransactions = (clone $baseQuery)->where('status', 'completed')->count();
        $refundedTransactions = (clone $baseQuery)->where('status', 'refunded')->count();
        $totalOmzet = (clone $baseQuery)->where('status', 'completed')->sum('total_amount');
        $todayTransactions = (clone $baseQuery)->whereOnDate('transaction_date', today())->count();
        $todayOmzet = (clone $baseQuery)
            ->where('status', 'completed')
            ->whereOnDate('transaction_date', today())
            ->sum('total_amount');

        return [
            Stat::make('Total Transaksi', $totalTransactions)
                ->description('Semua transaksi POS')
                ->descriptionIcon('heroicon-m-shopping-cart')
                ->color('primary'),

            Stat::make('Transaksi Selesai', $completedTransactions)
                ->description('Status selesai')
                ->descriptionIcon('heroicon-m-check-badge')
                ->color('success'),

            Stat::make('Transaksi Return', $refundedTransactions)
                ->description('Status dikembalikan')
                ->descriptionIcon('heroicon-m-arrow-uturn-left')
                ->color('warning'),

            Stat::make('Total Omzet', 'Rp '.number_format((float) $totalOmzet, 0, ',', '.'))
                ->description('Omzet dari transaksi selesai')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('success'),

            Stat::make('Transaksi Hari Ini', $todayTransactions)
                ->description('Jumlah transaksi hari ini')
                ->descriptionIcon('heroicon-m-shopping-bag')
                ->color('info'),

            Stat::make('Omzet Hari Ini', 'Rp '.number_format((float) $todayOmzet, 0, ',', '.'))
                ->description('Omzet transaksi selesai hari ini')
                ->descriptionIcon('heroicon-m-calendar-days')
                ->color('info'),
        ];
    }
}
