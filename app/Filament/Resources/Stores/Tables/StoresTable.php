<?php

namespace App\Filament\Resources\Stores\Tables;

use App\Support\MediaUrl;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class StoresTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('logo')
                    ->label('Logo')
                    ->getStateUsing(fn ($record) => MediaUrl::fromKey($record->logo))
                    ->defaultImageUrl('/assets/icons/ic-building-storefront.png'),

                TextColumn::make('name')
                    ->label('Nama Toko')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('store_type')
                    ->label('Tipe Toko')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'grocery' => 'Sembako',
                        'pharmacy' => 'Apotek',
                        'general' => 'General',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'grocery' => 'danger',
                        'pharmacy' => 'info',
                        'general' => 'gray',
                        default => 'gray',
                    })
                    ->icon(fn (string $state): string => match ($state) {
                        'grocery' => 'heroicon-o-shopping-bag',
                        'pharmacy' => 'heroicon-o-beaker',
                        'general' => 'heroicon-o-building-storefront',
                        default => 'heroicon-o-question-mark-circle',
                    }),

                TextColumn::make('phone')
                    ->label('No. Telepon')
                    ->searchable()
                    ->placeholder('Tidak ada')
                    ->copyable()
                    ->copyMessage('Nomor telepon disalin'),

                TextColumn::make('products_count')
                    ->label('Produk')
                    ->counts('products')
                    ->alignCenter()
                    ->badge()
                    ->color('primary'),

                TextColumn::make('display_order')
                    ->label('Urutan')
                    ->alignCenter()
                    ->badge()
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('is_official')
                    ->label('Official POS')
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Official' : 'Regular')
                    ->color(fn ($state) => $state ? 'success' : 'gray')
                    ->icon(fn ($state) => $state ? 'heroicon-o-check-circle' : 'heroicon-o-x-circle')
                    ->alignCenter(),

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
                SelectFilter::make('store_type')
                    ->label('Tipe Toko')
                    ->options([
                        'grocery' => 'Sembako',
                        'pharmacy' => 'Apotek',
                        'general' => 'General Store',
                    ]),

                SelectFilter::make('is_active')
                    ->label('Status')
                    ->options([
                        1 => 'Aktif',
                        0 => 'Tidak Aktif',
                    ]),

                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->defaultSort('display_order', 'asc');
    }
}
