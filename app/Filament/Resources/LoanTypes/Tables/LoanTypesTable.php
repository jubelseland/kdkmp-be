<?php

namespace App\Filament\Resources\LoanTypes\Tables;

use App\Support\CurrencyInputHelper;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class LoanTypesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('code')
                    ->label('Kode')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('min_amount')
                    ->label('Jumlah Minimum')
                    ->sortable()
                    ->prefix('Rp')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('max_amount')
                    ->label('Jumlah Maksimum')
                    ->sortable()
                    ->prefix('Rp')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('interest_rate')
                    ->label('Bunga Per Bulan')
                    ->sortable()
                    ->suffix('%')
                    ->formatStateUsing(fn ($state) => CurrencyInputHelper::formatPercent($state)),
                TextColumn::make('admin_fee')
                    ->label('Biaya Administrasi')
                    ->sortable()
                    ->prefix('Rp')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('provision_fee_value')
                    ->label('Biaya Provisi')
                    ->sortable()
                    ->formatStateUsing(function ($state, $record) {
                        $type = $record?->provision_fee_type;

                        if ($type === 'percentage') {
                            return CurrencyInputHelper::formatPercent($state).'%';
                        }

                        return 'Rp '.number_format((float) $state, 0, ',', '.');
                    }),
                TextColumn::make('other_fee_value')
                    ->label('Biaya Lain-Lain')
                    ->sortable()
                    ->formatStateUsing(function ($state, $record) {
                        $type = $record?->other_fee_type;

                        if ($type === 'percentage') {
                            return CurrencyInputHelper::formatPercent($state).'%';
                        }

                        return 'Rp '.number_format((float) $state, 0, ',', '.');
                    }),
                TextColumn::make('penalty_rate')
                    ->label('Denda Keterlambatan')
                    ->sortable()
                    ->suffix('%')
                    ->formatStateUsing(fn ($state) => CurrencyInputHelper::formatPercent($state)),
                ToggleColumn::make('is_active')
                    ->label('Status'),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
