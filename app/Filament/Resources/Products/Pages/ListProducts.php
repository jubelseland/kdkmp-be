<?php

namespace App\Filament\Resources\Products\Pages;

use App\Exports\ProductExport;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportExcel')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn () => Excel::download(
                    new ProductExport($this->getFilteredSortedTableQuery()),
                    'Data_Produk_'.now()->format('Y-m-d_His').'.xlsx',
                )),
            Action::make('import_products')
                ->label('Impor Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->visible(fn (): bool => auth()->user()?->can('create', Product::class) ?? false)
                ->url(fn (): string => ProductResource::getUrl('import')),
            CreateAction::make()
                ->label('Produk Baru')
                ->icon('heroicon-o-plus-circle'),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua Produk')
                ->icon('heroicon-o-cube')
                ->badge(Product::ownGoods()->count())
                ->badgeColor('gray'),

            'grocery' => Tab::make('Sembako')
                ->icon('heroicon-o-shopping-bag')
                ->badge(Product::ownGoods()->where('type', 'grocery')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('type', 'grocery')),

            'pharmacy' => Tab::make('Apotek')
                ->icon('heroicon-o-beaker')
                ->badge(Product::ownGoods()->where('type', 'pharmacy')->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('type', 'pharmacy')),

            'general' => Tab::make('General Store')
                ->icon('heroicon-o-building-storefront')
                ->badge(Product::ownGoods()->where('type', 'general')->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('type', 'general')),

            'featured' => Tab::make('Produk Unggulan')
                ->icon('heroicon-o-star')
                ->badge(Product::ownGoods()->where('is_featured', true)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_featured', true)),

            'low_stock' => Tab::make('Stok Rendah')
                ->icon('heroicon-o-exclamation-triangle')
                ->badge(Product::ownGoods()->where('stock_quantity', '<=', 10)->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('stock_quantity', '<=', 10)),

            'out_of_stock' => Tab::make('Stok Habis')
                ->icon('heroicon-o-x-circle')
                ->badge(Product::ownGoods()->where('stock_quantity', 0)->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('stock_quantity', 0)),
        ];
    }
}
