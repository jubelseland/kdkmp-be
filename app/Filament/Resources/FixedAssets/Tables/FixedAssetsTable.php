<?php

namespace App\Filament\Resources\FixedAssets\Tables;

use App\Models\FixedAsset;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class FixedAssetsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('asset_code')
                    ->label('Kode Aset')
                    ->sortable()
                    ->searchable()
                    ->weight('bold')
                    ->color('primary'),

                TextColumn::make('asset_name')
                    ->label('Nama Aset')
                    ->sortable()
                    ->searchable()
                    ->limit(50),

                TextColumn::make('asset_type')
                    ->label('Jenis')
                    ->sortable()
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'peralatan' => 'Peralatan',
                        'mesin' => 'Mesin',
                        'kendaraan' => 'Kendaraan',
                        'bangunan' => 'Bangunan',
                        'tanah' => 'Tanah',
                        'lainnya' => 'Lainnya',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'peralatan' => 'info',
                        'mesin' => 'warning',
                        'kendaraan' => 'success',
                        'bangunan' => 'danger',
                        'tanah' => 'gray',
                        default => 'gray',
                    }),

                TextColumn::make('purchase_date')
                    ->label('Tanggal Beli')
                    ->sortable()
                    ->date('d/m/Y'),

                TextColumn::make('purchase_price')
                    ->label('Harga Beli')
                    ->sortable()
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd(),

                TextColumn::make('current_book_value')
                    ->label('Nilai Buku')
                    ->sortable()
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd()
                    ->color(fn ($record) => $record->isFullyDepreciated() ? 'danger' : 'success'),

                TextColumn::make('accumulated_depreciation')
                    ->label('Akumulasi Penyusutan')
                    ->sortable()
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd(),

                TextColumn::make('getFormattedUsefulLife')
                    ->label('Umur Ekonomis')
                    ->getStateUsing(fn ($record) => $record->getFormattedUsefulLife())
                    ->sortable(query: function ($query, string $direction) {
                        return $query->orderBy('useful_life_value', $direction);
                    }),

                TextColumn::make('status')
                    ->label('Status')
                    ->sortable()
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'active' => 'Aktif',
                        'fully_depreciated' => 'Habis Disusutkan',
                        'disposed' => 'Dilepas',
                        'sold' => 'Terjual',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'active' => 'success',
                        'fully_depreciated' => 'gray',
                        'disposed' => 'warning',
                        'sold' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('chartOfAccount.code')
                    ->label('Akun Aset')
                    ->sortable()
                    ->searchable(),
            ])
            ->filters([
                SelectFilter::make('asset_type')
                    ->label('Jenis Aset')
                    ->options([
                        'peralatan' => 'Peralatan',
                        'mesin' => 'Mesin',
                        'kendaraan' => 'Kendaraan',
                        'bangunan' => 'Bangunan',
                        'tanah' => 'Tanah',
                        'lainnya' => 'Lainnya',
                    ]),

                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'active' => 'Aktif',
                        'fully_depreciated' => 'Habis Disusutkan',
                        'disposed' => 'Dilepas',
                        'sold' => 'Terjual',
                    ]),

                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (Collection $records): void {
                            foreach ($records as $record) {
                                if ($record instanceof FixedAsset && ! $record->canBeDeleted()) {
                                    Notification::make()
                                        ->title('Tidak dapat menghapus')
                                        ->body($record->deleteBlockedReason() ?? 'Salah satu aset tidak dapat dihapus.')
                                        ->danger()
                                        ->send();

                                    throw new Halt;
                                }
                            }
                        }),
                    ForceDeleteBulkAction::make()
                        ->before(function (Collection $records): void {
                            foreach ($records as $record) {
                                if ($record instanceof FixedAsset && ! $record->canBeDeleted()) {
                                    Notification::make()
                                        ->title('Tidak dapat menghapus permanen')
                                        ->body($record->deleteBlockedReason() ?? 'Salah satu aset tidak dapat dihapus.')
                                        ->danger()
                                        ->send();

                                    throw new Halt;
                                }
                            }
                        }),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
