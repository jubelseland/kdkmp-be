<?php

namespace App\Filament\Resources\Products\Tables;

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\RowActions;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Barang titipan punya bagiannya sendiri (ConsignedProductsTable).
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->ownGoods())
            ->columns([
                ImageColumn::make('image_urls')
                    ->label('Gambar')
                    ->imageHeight(40)
                    ->circular()
                    ->stacked()
                    ->defaultImageUrl(asset('assets/icons/ic-cube.png')),

                TextColumn::make('name')
                    ->label('Nama Produk')
                    ->words(3)
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn ($record) => collect([
                        $record->sku ? "SKU: {$record->sku}" : null,
                        $record->barcode ? "Barcode: {$record->barcode}" : null,
                    ])->filter()->implode(' | ')),

                TextColumn::make('type')
                    ->label('Tipe')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->icon(fn ($state) => match ($state) {
                        'grocery' => 'heroicon-o-shopping-bag',
                        'pharmacy' => 'heroicon-o-beaker',
                        'general' => 'heroicon-o-building-storefront',
                        default => null,
                    })
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'grocery' => 'Sembako',
                        'pharmacy' => 'Apotek',
                        'general' => 'General',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'grocery' => 'danger',
                        'pharmacy' => 'info',
                        'general' => 'gray',
                        default => 'gray',
                    }),

                TextColumn::make('store.name')
                    ->label('Toko')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('selling_price')
                    ->label('Harga Jual')
                    ->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.'))
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('member_selling_price')
                    ->label('Harga Anggota')
                    ->formatStateUsing(fn ($state) => $state !== null ? 'Rp '.number_format((float) $state, 0, ',', '.') : '—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('purchase_price')
                    ->label('Harga Beli')
                    ->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('stock_quantity')
                    ->label('Stok')
                    ->numeric()
                    ->sortable()
                    ->alignCenter()
                    ->badge()
                    ->color(fn ($state) => $state > 10 ? 'success' : ($state > 0 ? 'warning' : 'danger')),

                TextColumn::make('unit')
                    ->label('Satuan')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('weight')
                    ->label('Berat')
                    ->formatStateUsing(fn ($state) => $state ? $state.' kg' : '-')
                    ->alignCenter()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('categories.name')
                    ->label('Kategori')
                    ->badge()
                    ->separator(', ')
                    ->color('info')
                    ->limit(2)
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->tooltip(function ($record) {
                        return $record->categories->pluck('name')->join(', ');
                    }),

                IconColumn::make('requires_prescription')
                    ->label('Resep')
                    ->boolean()
                    ->alignCenter()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('expiry_date')
                    ->label('Kadaluarsa')
                    ->placeholder('Tidak diisi')
                    ->date('d M Y')
                    ->sortable()
                    ->color(fn ($state) => $state && $state < now()->addDays(30) ? 'danger' : 'gray')
                    ->toggleable(isToggledHiddenByDefault: true),

                IconColumn::make('is_featured')
                    ->label('Unggulan')
                    ->boolean()
                    ->alignCenter()
                    ->icon(fn ($state) => $state ? 'heroicon-o-star' : 'heroicon-o-star')
                    ->color(fn ($state) => $state ? 'warning' : 'gray'),

                ToggleColumn::make('is_active')
                    ->label('Status'),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label('Diupdate')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Tipe Produk')
                    ->options([
                        'grocery' => 'Sembako',
                        'pharmacy' => 'Apotek',
                        'general' => 'General Store',
                    ]),

                SelectFilter::make('store_id')
                    ->label('Toko')
                    ->relationship('store', 'name')
                    ->searchable()
                    ->preload()
                    ->placeholder('Semua toko'),

                SelectFilter::make('is_featured')
                    ->label('Produk Unggulan')
                    ->options([
                        1 => 'Ya',
                        0 => 'Tidak',
                    ]),

                SelectFilter::make('is_active')
                    ->label('Status')
                    ->options([
                        1 => 'Aktif',
                        0 => 'Tidak Aktif',
                    ]),

                SelectFilter::make('requires_prescription')
                    ->label('Memerlukan Resep')
                    ->options([
                        1 => 'Ya',
                        0 => 'Tidak',
                    ]),

                TrashedFilter::make(),
            ])
            // Titik tiga hanya bila ≥2 aksi tampil di baris; 1 aksi tampil langsung; 0 aksi tanpa tombol (RowActions).
            ->recordActions([
                ...RowActions::make([
                    fn (): Action => ViewAction::make(),
                    fn (): Action => EditAction::make(),
                    fn (): Action => self::stockCardAction(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function stockCardAction(): Action
    {
        return Action::make('stock_card')
            ->label('Kartu Stok')
            ->icon('heroicon-o-clipboard-document-list')
            ->color('gray')
            ->visible(fn (Product $record): bool => (bool) $record->store?->is_official
                && (auth()->user()?->can('viewStockCard', $record) ?? false))
            ->url(fn (Product $record): string => ProductResource::getUrl('stock-card', ['record' => $record]));
    }
}
