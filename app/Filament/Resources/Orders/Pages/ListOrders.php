<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Widgets\OrderOverview;
use App\Models\Order;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // CreateAction::make()
            //     ->label('Tambah Pesanan')
            //     ->icon('heroicon-o-plus-circle'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            OrderOverview::class,
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')
                ->icon('heroicon-o-rectangle-stack')
                ->badge(Order::count())
                ->badgeColor('gray'),

            'pending' => Tab::make('Pending')
                ->icon('heroicon-o-clock')
                ->badge(Order::where('status', 'pending')->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('status', 'pending')),

            // 'confirmed' => Tab::make('Confirmed')
            //     ->icon('heroicon-o-check-badge')
            //     ->badge(Order::where('status', 'confirmed')->count())
            //     ->badgeColor('info')
            //     ->modifyQueryUsing(fn(Builder $query) => $query->where('status', 'confirmed')),

            'processed' => Tab::make('Diproses')
                ->icon('heroicon-o-cog-6-tooth')
                ->badge(Order::where('status', 'processed')->count())
                ->badgeColor('primary')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('status', 'processed')),

            'on_delivery' => Tab::make('Dikirim')
                ->icon('heroicon-o-truck')
                ->badge(Order::where('status', 'on_delivery')->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('status', 'on_delivery')),

            'delivered' => Tab::make('Terkirim')
                ->icon('heroicon-o-home-modern')
                ->badge(Order::where('status', 'delivered')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('status', 'delivered')),

            'completed' => Tab::make('Selesai')
                ->icon('heroicon-o-check-circle')
                ->badge(Order::where('status', 'completed')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('status', 'completed')),

            'cancelled' => Tab::make('Dibatalkan')
                ->icon('heroicon-o-x-circle')
                ->badge(Order::where('status', 'cancelled')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('status', 'cancelled')),
        ];
    }
}
