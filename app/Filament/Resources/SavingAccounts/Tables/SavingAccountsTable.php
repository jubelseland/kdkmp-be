<?php

namespace App\Filament\Resources\SavingAccounts\Tables;

use App\Models\SavingType;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class SavingAccountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('member.full_name')
                    ->label('Nama Anggota')
                    ->description(fn ($record) => $record->member?->member_number)
                    ->sortable()
                    ->searchable(),
                TextColumn::make('savingType.name')
                    ->label('Jenis Simpanan')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('account_number')
                    ->label('No. Rekening')
                    ->searchable(),
                TextColumn::make('balance')
                    ->label('Saldo')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('total_deposits')
                    ->label('Total Setoran')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('total_withdrawals')
                    ->label('Total Penarikan')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
            ])
            ->filters([
                // Filter berdasarkan jenis simpanan
                SelectFilter::make('saving_type_id')
                    ->label('Jenis Simpanan')
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->options(
                        SavingType::query()
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->toArray()
                    ),
                TrashedFilter::make(),
            ])
            ->recordActions([
                // EditAction::make(),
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
