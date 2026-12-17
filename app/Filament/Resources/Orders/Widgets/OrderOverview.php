<?php

namespace App\Filament\Resources\Orders\Widgets;

use App\Models\Order;
use App\Support\DailyCountSeries;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class OrderOverview extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $totalOrders = $this->scopedOrders()->count();
        $pendingOrders = $this->scopedOrders()->where('status', 'pending')->count();
        $processedOrders = $this->scopedOrders()->whereIn('status', ['processed', 'on_delivery'])->count();
        $completedOrders = $this->scopedOrders()->whereIn('status', ['delivered', 'completed'])->count();
        $cancelledOrders = $this->scopedOrders()->where('status', 'cancelled')->count();

        $totalRevenue = $this->scopedOrders()->whereIn('status', ['delivered', 'completed'])->sum('total_amount');
        $todayOrders = $this->scopedOrders()->whereOnDate('order_date', today())->count();
        $todayRevenue = $this->scopedOrders()->whereOnDate('order_date', today())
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
        $chartData = DailyCountSeries::lastDays($this->scopedOrders(), 'order_date');

        return $chartData;
    }

    private function scopedOrders(): Builder
    {
        $cooperativeId = Filament::getTenant()?->getKey() ?? Auth::user()?->cooperative_id;

        return Order::query()
            ->when($cooperativeId !== null, fn (Builder $query) => $query->where('cooperative_id', (int) $cooperativeId));
    }
}
