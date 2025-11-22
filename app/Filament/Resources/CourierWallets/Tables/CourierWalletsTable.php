<?php

namespace App\Filament\Resources\CourierWallets\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CourierWalletsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('courier.code')
                    ->label('Kode Kurir')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('courier.name')
                    ->label('Nama Kurir')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('courier.phone')
                    ->label('No. HP')
                    ->searchable(),
                TextColumn::make('balance')
                    ->label('Saldo')
                    ->money('IDR')
                    ->sortable()
                    ->summarize([
                        \Filament\Tables\Columns\Summarizers\Sum::make()
                            ->money('IDR')
                            ->label('Total Saldo'),
                    ]),
                TextColumn::make('total_earned')
                    ->label('Total Pendapatan')
                    ->money('IDR')
                    ->sortable()
                    ->summarize([
                        \Filament\Tables\Columns\Summarizers\Sum::make()
                            ->money('IDR')
                            ->label('Total Pendapatan'),
                    ]),
                TextColumn::make('total_withdrawn')
                    ->label('Total Penarikan')
                    ->money('IDR')
                    ->sortable()
                    ->summarize([
                        \Filament\Tables\Columns\Summarizers\Sum::make()
                            ->money('IDR')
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
