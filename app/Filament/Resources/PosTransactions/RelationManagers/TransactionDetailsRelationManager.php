<?php

namespace App\Filament\Resources\PosTransactions\RelationManagers;

use App\Models\PosTransactionDetail;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\Summarizers\Count;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Number;

class TransactionDetailsRelationManager extends RelationManager
{
    protected static string $relationship = 'details';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Detail Transaksi';
    }

    protected static bool $isLazy = false;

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
                    // Barang timbangan: jumlahnya satu penimbangan, beratnya ada di satuannya.
                    ->description(fn (PosTransactionDetail $record): ?string => $record->product?->is_weighed ? $record->unit_label : null)
                    ->summarize(Sum::make()->label('Total Qty')),
                TextColumn::make('discount_per_item')
                    ->label('Diskon/Item')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(Sum::make()->label('Total Diskon/Item')->money('IDR', decimalPlaces: 0)),
                TextColumn::make('subtotal')
                    ->label('Subtotal')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(Sum::make()->label('Total Subtotal')->money('IDR', decimalPlaces: 0)),
                TextColumn::make('profit')
                    ->label('Profit/Item')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize([
                        Sum::make()
                            ->label('Total Profit Item')
                            ->money('IDR', decimalPlaces: 0),
                        // Diskon transaksi (level order) dialokasikan ke kolom profit sebagai pengurang
                        Summarizer::make()
                            ->label('Diskon Transaksi')
                            ->using(function (Builder $query): string {
                                $txn = $this->getOwnerRecord();
                                $discountAmount = (float) ($txn->discount_amount ?? 0);

                                if ($discountAmount <= 0) {
                                    return '−  Rp 0';
                                }

                                return '− '.Number::currency($discountAmount, 'IDR', 'id', 0);
                            }),
                        Summarizer::make()
                            ->label('Profit Bersih')
                            ->using(function (Builder $query): string {
                                $txn = $this->getOwnerRecord();
                                $totalProfitItems = (float) $query->sum('profit');
                                $discountAmount = (float) ($txn->discount_amount ?? 0);
                                $netProfit = $totalProfitItems - $discountAmount;

                                return Number::currency($netProfit, 'IDR', 'id', 0);
                            }),
                    ]),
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
