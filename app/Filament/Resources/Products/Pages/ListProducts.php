<?php

namespace App\Filament\Resources\Products\Pages;

use App\Exports\ProductExport;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\ConsignmentScreen;
use App\Models\Product;
use App\Services\Consignment\ConsignmentReportService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Maatwebsite\Excel\Facades\Excel;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    /** Bagian yang dibuka: barang toko atau barang titipan. */
    #[Locked]
    #[Url(as: 'jenis')]
    public ?string $kind = null;

    /** @var array<int, CarbonImmutable|null> Dihitung sekali untuk semua baris yang tampil. */
    private array $dueDates = [];

    public function showsConsignedGoods(): bool
    {
        return ProductResource::canViewConsignedGoods()
            && ($this->kind === ProductResource::KIND_CONSIGNED || ! ProductResource::canViewOwnGoods());
    }

    public function getSubheading(): ?string
    {
        return $this->showsConsignedGoods()
            ? app(ConsignmentReportService::class)->nearExpiryNotice(ConsignmentScreen::cooperativeId())
            : null;
    }

    public function dueDate(Product $product): ?CarbonImmutable
    {
        if (! array_key_exists($product->id, $this->dueDates)) {
            $products = collect($this->getTableRecords()->all())->push($product)->unique('id');
            $dates = app(ConsignmentReportService::class)->countDueDates($products->where('stock_quantity', '>', 0));
            $this->dueDates = $products->mapWithKeys(fn (Product $row): array => [$row->id => $dates[$row->id] ?? null])->all();
        }

        return $this->dueDates[$product->id];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.resources.products.kind-tabs')
                ->visible(fn (): bool => ProductResource::canViewOwnGoods() && ProductResource::canViewConsignedGoods())
                ->viewData(fn (): array => [
                    'active' => $this->showsConsignedGoods() ? ProductResource::KIND_CONSIGNED : ProductResource::KIND_OWN,
                    'tabs' => [ProductResource::KIND_OWN => 'Barang Toko', ProductResource::KIND_CONSIGNED => 'Barang Titipan'],
                ]),
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportExcel')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn (): bool => ! $this->showsConsignedGoods())
                ->action(fn () => Excel::download(
                    new ProductExport($this->getFilteredSortedTableQuery()),
                    'Data_Produk_'.now()->format('Y-m-d_His').'.xlsx',
                )),
            Action::make('import_products')
                ->label('Impor Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->visible(fn (): bool => ! $this->showsConsignedGoods() && (auth()->user()?->can('create', Product::class) ?? false))
                ->url(fn (): string => ProductResource::getUrl('import')),
            CreateAction::make()
                ->label('Produk Baru')
                ->icon('heroicon-o-plus-circle')
                ->url(fn (): string => ProductResource::getUrl('create', $this->showsConsignedGoods() ? ['jenis' => ProductResource::KIND_CONSIGNED] : [])),
        ];
    }

    public function getTabs(): array
    {
        if ($this->showsConsignedGoods()) {
            return [];
        }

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
