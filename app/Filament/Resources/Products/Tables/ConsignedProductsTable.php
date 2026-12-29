<?php

declare(strict_types=1);

namespace App\Filament\Resources\Products\Tables;

use App\Enums\ConsignmentCategory;
use App\Filament\Resources\Consignments\Actions\PrintConsignmentAction;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\ConsignmentScreen;
use App\Filament\Support\RowActions;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentDocumentBuilder;
use App\Services\Consignment\ConsignmentProductService;
use App\Support\ConsignmentQuantity;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Bagian Barang Titipan di menu Produk. Stoknya hanya bergerak lewat dokumen di menu Konsinyasi. */
class ConsignedProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->consigned()
                ->with(['supplier.member', 'consignmentTerm', 'store'])
                ->select('products.*')
                ->selectSub(
                    ProductStockLayer::query()
                        ->join('consignment_receipt_items as item', 'item.id', '=', 'product_stock_layers.consignment_receipt_item_id')
                        ->whereColumn('product_stock_layers.product_id', 'products.id')
                        ->where('product_stock_layers.quantity_remaining', '>', 0)
                        ->selectRaw('MIN(item.expires_on)'),
                    'nearest_expiry',
                ))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Barang')
                    ->description(fn (Product $record): string => $record->consignment_category->label().' · '.$record->barcode)
                    ->searchable(['name', 'barcode'])
                    ->sortable(),
                TextColumn::make('supplier.name')
                    ->label('Penitip')
                    ->description(fn (Product $record): ?string => $record->supplier?->membershipLabel())
                    ->searchable(),
                TextColumn::make('selling_price')
                    ->label('Harga jual')
                    ->formatStateUsing(fn (Product $record): string => ConsignmentScreen::money($record->selling_price).($record->is_weighed ? '/kg' : ''))
                    ->description(fn (Product $record): ?string => $record->consignmentTerm?->describe())
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('stock_quantity')
                    ->label('Sisa di catatan')
                    ->formatStateUsing(fn (Product $record): string => ConsignmentQuantity::format($record, $record->stock_quantity))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('nearest_expiry')
                    ->label('Kedaluwarsa terdekat')
                    ->date('d M Y')
                    ->placeholder('-')
                    ->color(fn (Product $record): ?string => $record->nearest_expiry !== null
                        && CarbonImmutable::parse($record->nearest_expiry)->lte(today()->addDays((int) $record->expiry_alert_days)) ? 'warning' : null)
                    ->sortable(),
                TextColumn::make('count_due')
                    ->label('Dihitung paling lambat')
                    ->state(fn (Product $record, ListProducts $livewire): ?string => $livewire->dueDate($record)?->translatedFormat('d M Y'))
                    ->placeholder('-')
                    ->color(fn (Product $record, ListProducts $livewire): ?string => $livewire->dueDate($record)?->lte(today()) ? 'danger' : null),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Dijual' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('consignment_category')->label('Kategori barang')->options(ConsignmentCategory::options()),
                TernaryFilter::make('is_active')->label('Status')->trueLabel('Dijual')->falseLabel('Nonaktif'),
            ])
            ->searchPlaceholder('Cari barang, barcode, atau penitip')
            ->emptyStateIcon('heroicon-o-cube')
            ->emptyStateHeading('Belum ada barang titipan')
            ->emptyStateDescription('Tekan Produk Baru dan pilih Barang titipan, lalu catat jumlahnya di Konsinyasi, Titip Masuk.')
            ->recordActions([
                ...RowActions::make([
                    fn (): Action => EditAction::make()->label('Ubah'),
                    fn (): Action => ProductsTable::stockCardAction(),
                    fn (): Action => PrintConsignmentAction::make('printLabel', 'Cetak label', fn (Product $record): array => [
                        'labels' => [app(ConsignmentDocumentBuilder::class)->label($record)],
                    ]),
                    fn (): Action => Action::make('priceHistory')
                        ->label('Riwayat harga')
                        ->icon(Heroicon::OutlinedClock)
                        ->color('gray')
                        ->modalHeading(fn (Product $record): string => "Riwayat harga {$record->name}")
                        ->modalContent(fn (Product $record) => view('filament.consignment.price-history', [
                            'terms' => $record->consignmentTerms()->with('changer')->limit(50)->get(),
                        ]))
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('Tutup'),
                    fn (): Action => self::activeAction(),
                ]),
            ]);
    }

    private static function activeAction(): Action
    {
        return Action::make('toggleActive')
            ->label(fn (Product $record): string => $record->is_active ? 'Nonaktifkan' : 'Jual lagi')
            ->icon(fn (Product $record): Heroicon => $record->is_active ? Heroicon::OutlinedPause : Heroicon::OutlinedPlay)
            ->color(fn (Product $record): string => $record->is_active ? 'danger' : 'success')
            ->visible(fn (Product $record): bool => ProductResource::canEdit($record))
            ->requiresConfirmation()
            ->action(function (Product $record): void {
                $active = ! $record->is_active;
                ConsignmentScreen::attempt('Status belum diubah', fn () => app(ConsignmentProductService::class)->setActive($record, $active, ConsignmentScreen::user()));
                ConsignmentScreen::success($active ? 'Barang dijual lagi' : 'Barang dinonaktifkan');
            });
    }
}
