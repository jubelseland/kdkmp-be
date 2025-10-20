<?php

namespace App\Filament\Resources\Stores\Pages;

use App\Filament\Resources\Stores\StoreResource;
use App\Models\Store;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListStores extends ListRecords
{
    protected static string $resource = StoreResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Toko Baru')
                ->icon('heroicon-o-plus-circle')
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua Toko')
                ->icon('heroicon-o-building-storefront')
                ->badge(Store::count())
                ->badgeColor('gray'),

            'grocery' => Tab::make('Sembako')
                ->icon('heroicon-o-shopping-bag')
                ->badge(Store::where('store_type', 'grocery')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('store_type', 'grocery')),

            'pharmacy' => Tab::make('Apotek')
                ->icon('heroicon-o-beaker')
                ->badge(Store::where('store_type', 'pharmacy')->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('store_type', 'pharmacy')),

            'general' => Tab::make('General Store')
                ->icon('heroicon-o-building-office-2')
                ->badge(Store::where('store_type', 'general')->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('store_type', 'general')),
        ];
    }
}
