<?php

namespace App\Filament\Resources\Orders\Widgets;

use App\Models\Order;
use App\Support\DailyCountSeries;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class OrderOverview extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $totalOrders = Order::count();
        $pendingOrders = Order::where('status', 'pending')->count();
        $processedOrders = Order::whereIn('status', ['processed', 'on_delivery'])->count();
        $completedOrders = Order::whereIn('status', ['delivered', 'completed'])->count();
        $cancelledOrders = Order::where('status', 'cancelled')->count();

        $totalRevenue = Order::whereIn('status', ['delivered', 'completed'])->sum('total_amount');
        $todayOrders = Order::whereOnDate('order_date', today())->count();
        $todayRevenue = Order::whereOnDate('order_date', today())
            ->whereIn('status', ['delivered', 'completed'])
            ->sum('total_amount');

        return [
            Stat::make('Total Pesanan', $totalOrders)
                ->description('Semua pesanan')
                ->descriptionIcon('heroicon-m-shopping-cart')
                ->color('primary')
                ->chart($this->getOrderChart()),

            Stat::make('Menunggu', $pendingOrders)
                ->description('Pesanan yang menunggu konfirmasi')
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning'),

            // Stat::make('Diproses', $processedOrders)
            //     ->description('Pesanan sedang diproses')
            //     ->descriptionIcon('heroicon-m-cog-6-tooth')
            //     ->color('info'),

            Stat::make('Selesai', $completedOrders)
                ->description('Pesanan yang sudah selesai')
                ->descriptionIcon('heroicon-m-check-badge')
                ->color('success'),

            // Stat::make('Dibatalkan', $cancelledOrders)
            //     ->description('Pesanan yang dibatalkan')
            //     ->descriptionIcon('heroicon-m-x-circle')
            //     ->color('danger'),

            Stat::make('Total Revenue', 'Rp '.number_format($totalRevenue, 0, ',', '.'))
                ->description('Total pendapatan dari pesanan selesai')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('success'),

            Stat::make('Hari Ini', $todayOrders)
                ->description('Pesanan hari ini')
                ->descriptionIcon('heroicon-m-calendar-days')
                ->color('info'),

            Stat::make('Revenue Hari Ini', 'Rp '.number_format($todayRevenue, 0, ',', '.'))
                ->description('Pendapatan hari ini')
                ->descriptionIcon('heroicon-m-currency-dollar')
                ->color('success'),
        ];
    }

    protected function getOrderChart(): array
    {
        // Get last 7 days of order data
        $chartData = DailyCountSeries::lastDays(Order::query(), 'order_date');

        return $chartData;
    }
}
