<?php

namespace App\Filament\Resources\ProgramPackages\Tables;

use App\Models\ProgramPackage;
use App\Support\MediaUrl;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Filament\Actions\BulkActionGroup;
use Illuminate\Support\Str;

class ProgramPackagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('images')
                    ->label('Gambar')
                    ->circular()
                    ->stacked()
                    ->limit(3)
                    ->overlap(4)
                    ->getStateUsing(function ($record) {
                        $paths = $record->images ?? [];
                        if (! is_array($paths)) {
                            return [];
                        }

                        return array_values(array_filter(array_map(
                            fn ($p) => MediaUrl::fromKey($p),
                            $paths
                        )));
                    }),
                TextColumn::make('programType.name')
                    ->label('Jenis Tabungan')
                    ->badge()
                    ->color('info')
                    ->icon(Heroicon::Banknotes)
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Nama Paket')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('partner.name')
                    ->label('Mitra Tabungan')
                    ->badge()
                    ->color('success')
                    ->icon(Heroicon::UserGroup)
                    ->sortable(),
                TextColumn::make('price')
                    ->label('Harga')
                    ->money('idr', decimalPlaces: 0)
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('variants_count')
                    ->label('Varian')
                    ->counts('variants')
                    ->badge()
                    ->color(fn($state) => $state > 0 ? 'warning' : 'gray')
                    ->icon(fn($state) => $state > 0 ? Heroicon::SquaresPlus : null)
                    ->toggleable(),
                ToggleColumn::make('is_active')
                    ->label('Status')
                    ->alignCenter(),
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
                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make()
                        ->color('warning'),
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
