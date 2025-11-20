<?php

namespace App\Filament\Resources\PosTransactions\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\Summarizers\Count;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class TransactionDetailsRelationManager extends RelationManager
{
    /**
     * Nama relasi pada model PosTransaction.
     */
    protected static string $relationship = 'details';

    /**
     * Judul tampilan relation manager.
     */
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Detail Transaksi';
    }

    protected static bool $isLazy = false;

    /**
     * Tabel tampilan detail transaksi (read-only).
     */
    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('product_name')
            ->columns([
                TextColumn::make('product.name')
                    ->label('Produk')
                    ->searchable(),
                TextColumn::make('sku')
                    ->label('SKU')
                    ->searchable()
                    ->summarize(Count::make()->label('Jumlah Item')),
                TextColumn::make('cost_price')
                    ->label('Harga Modal')
                    ->money('IDR', decimalPlaces: 0),
                TextColumn::make('unit_price')
                    ->label('Harga Jual')
                    ->money('IDR', decimalPlaces: 0),
                TextColumn::make('quantity')
                    ->label('Qty')
                    ->summarize(Sum::make()->label('Total Qty')),
                TextColumn::make('discount_per_item')
                    ->label('Diskon/Item')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(Sum::make()->label('Total Diskon')->money('IDR', decimalPlaces: 0)),
                TextColumn::make('subtotal')
                    ->label('Subtotal')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(Sum::make()->label('Total Subtotal')->money('IDR', decimalPlaces: 0)),
                TextColumn::make('profit')
                    ->label('Profit')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(Sum::make()->label('Total Profit')->money('IDR', decimalPlaces: 0)),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Diubah')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ]);
    }
}
