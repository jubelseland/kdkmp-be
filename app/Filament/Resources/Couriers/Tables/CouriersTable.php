<?php

namespace App\Filament\Resources\Couriers\Tables;

use App\Models\Courier;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class CouriersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                ImageColumn::make('photo')
                    ->label('Foto')
                    ->circular()
                    ->disk('public'),
                TextColumn::make('code')
                    ->label('ID Driver')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('nik')
                    ->label('NIK')
                    ->toggleable()
                    ->searchable(),
                TextColumn::make('phone')
                    ->label('Kontak')
                    ->toggleable()
                    ->searchable(),
                TextColumn::make('vehicle_type')
                    ->label('Kendaraan')
                    ->badge()
                    ->colors([
                        'success' => 'motorcycle',
                        'warning' => 'bicycle',
                        'danger' => 'car',
                    ])
                    ->icons([
                        'heroicon-o-truck' => 'car',
                        'heroicon-o-sparkles' => 'motorcycle',
                        'heroicon-o-academic-cap' => 'bicycle',
                    ])
                    ->formatStateUsing(fn(string $state) => match ($state) {
                        'motorcycle' => 'Motor',
                        'bicycle' => 'Sepeda',
                        'car' => 'Mobil',
                        default => $state,
                    }),
                TextColumn::make('vehicle_number')
                    ->label('Nomor Kendaraan')
                    ->searchable(),
                TextColumn::make('vehicle_brand')
                    ->label('Merk Kendaraan')
                    ->searchable(),
                TextColumn::make('vehicle_year')
                    ->label('Tahun Pembuatan')
                    ->searchable(),
                TextColumn::make('total_deliveries')
                    ->label('Total Pengantaran')
                    ->sortable()
                    ->numeric(),
                IconColumn::make('is_available')
                    ->label('Onbid')
                    ->boolean()
                    ->alignCenter(),
                ToggleColumn::make('is_active')
                    ->label('Status')
                    ->alignCenter(),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('vehicle_type')
                    ->label('Jenis Kendaraan')
                    ->options([
                        'motorcycle' => 'Motor',
                        'bicycle' => 'Sepeda',
                        'car' => 'Mobil',
                    ]),
                TernaryFilter::make('is_available')
                    ->label('Ketersediaan')
                    ->placeholder('Semua')
                    ->trueLabel('Siap bertugas')
                    ->falseLabel('Tidak tersedia'),
                TernaryFilter::make('is_active')
                    ->label('Status Aktif')
                    ->placeholder('Semua')
                    ->trueLabel('Aktif')
                    ->falseLabel('Nonaktif'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make()
                        ->color('warning'),
                    RestoreAction::make(),
                    DeleteAction::make(),
                ]),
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
