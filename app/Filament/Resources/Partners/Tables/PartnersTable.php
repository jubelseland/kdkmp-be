<?php

namespace App\Filament\Resources\Partners\Tables;

use App\Models\Partner;
use App\Support\MediaUrl;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Actions\ActionGroup;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class PartnersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('logo')
                    ->label('Logo')
                    ->imageHeight(40)
                    ->circular()
                    ->getStateUsing(fn ($record) => MediaUrl::fromKey($record->logo)),
                TextColumn::make('programType.name')
                    ->label('Jenis Program')
                    ->badge()
                    ->color('info')
                    ->icon('heroicon-o-banknotes')
                    ->sortable(),
                TextColumn::make('name')
                    ->description(fn(Partner $record) => $record->license_number)
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('sk_number')
                    ->label('Nomor SK')
                    ->placeholder('Belum diisi')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: false),
                TextColumn::make('contact_person')
                    ->label('PIC')
                    ->description(fn(Partner $record) => $record->phone)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->icon(Heroicon::Envelope)
                    ->searchable(),
                TextColumn::make('website')
                    ->label('Website')
                    ->icon(Heroicon::GlobeAlt)
                    ->iconPosition(IconPosition::After)
                    ->url(fn(Partner $record) => $record->website)
                    ->toggleable(isToggledHiddenByDefault: false),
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
