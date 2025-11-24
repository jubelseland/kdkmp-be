<?php

namespace App\Filament\Resources\CourierWallets\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use App\Models\CourierWallet;

class CourierWalletsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('courier.code')
                    ->label('ID Kurir')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('courier.name')
                    ->label('Nama Kurir')
                    ->description(fn(CourierWallet $record) => $record->courier->phone)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('balance')
                    ->label('Saldo')
                    ->money('IDR', decimalPlaces: 0)
                    ->sortable()
                    ->summarize([
                        \Filament\Tables\Columns\Summarizers\Sum::make()
                            ->money('IDR', decimalPlaces: 0)
                            ->label('Total Saldo'),
                    ]),
                TextColumn::make('total_earned')
                    ->label('Total Pendapatan')
                    ->money('IDR', decimalPlaces: 0)
                    ->sortable()
                    ->summarize([
                        \Filament\Tables\Columns\Summarizers\Sum::make()
                            ->money('IDR', decimalPlaces: 0)
                            ->label('Total Pendapatan'),
                    ]),
                TextColumn::make('total_withdrawn')
                    ->label('Total Penarikan')
                    ->money('IDR', decimalPlaces: 0)
                    ->sortable()
                    ->summarize([
                        \Filament\Tables\Columns\Summarizers\Sum::make()
                            ->money('IDR', decimalPlaces: 0)
                            ->label('Total Penarikan'),
                    ]),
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
                //
            ])
            ->recordActions([
                // View only - no edit/delete
            ])
            ->defaultSort('courier.name', 'asc');
    }
}
