<?php

namespace App\Filament\Resources\CourierBankAccounts\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class CourierBankAccountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('courier.name')
                    ->label('Nama Kurir')
                    ->formatStateUsing(function ($record) {
                        $courierName = $record->courier->name ?? 'N/A';
                        $courierCode = $record->courier->code ?? 'N/A';
                        return "<div class='text-sm'>
                                    <div class='font-medium text-gray-900'>{$courierName}</div>
                                    <div class='text-gray-500'>{$courierCode}</div>
                                </div>";
                    })
                    ->html()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('bank_name')
                    ->label('Nama Bank')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('account_number')
                    ->label('Nomor Rekening')
                    ->searchable()
                    ->copyable()
                    ->copyMessage('Nomor rekening disalin'),
                TextColumn::make('account_holder_name')
                    ->label('Nama Pemilik')
                    ->searchable(),
                IconColumn::make('is_primary')
                    ->label('Utama')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('gray')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->defaultSort('is_primary', 'desc');
    }
}
