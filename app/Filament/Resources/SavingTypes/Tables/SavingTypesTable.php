<?php

namespace App\Filament\Resources\SavingTypes\Tables;

use App\Filament\Resources\SavingTypes\Actions\BackfillSavingAccountsAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class SavingTypesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Jenis Simpanan')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('code')
                    ->label('Kode')
                    ->sortable()
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('minimum_amount')
                    ->label('Jumlah Minimum')
                    ->sortable()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                IconColumn::make('is_mandatory')
                    ->label('Wajib')
                    ->boolean(),
                IconColumn::make('is_withdrawable')
                    ->label('Bisa Ditarik')
                    ->boolean(),
                IconColumn::make('is_auto_generate_monthly')
                    ->label('Auto Generate')
                    ->boolean(),
                TextColumn::make('monthly_due_date')
                    ->label('Jatuh Tempo')
                    ->prefix('Tanggal ')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: false),
                ToggleColumn::make('is_active')
                    ->label('Status'),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                BackfillSavingAccountsAction::make(),
                ViewAction::make(),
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
