<?php

namespace App\Filament\Resources\CourierEducationContents\Tables;

use App\Models\CourierEducationContent;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CourierEducationContentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label('Judul')
                    ->searchable()
                    ->weight(FontWeight::SemiBold)
                    ->limit(50)
                    ->tooltip(fn($record) => $record->title)
                    ->sortable(),

                TextColumn::make('description')
                    ->label('Deskripsi')
                    ->limit(40)
                    ->tooltip(fn($record) => $record->description)
                    ->toggleable()
                    ->wrap(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        CourierEducationContent::STATUS_DRAFT => 'gray',
                        CourierEducationContent::STATUS_PUBLISHED => 'success',
                        CourierEducationContent::STATUS_ARCHIVED => 'warning',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        CourierEducationContent::STATUS_DRAFT => 'Draft',
                        CourierEducationContent::STATUS_PUBLISHED => 'Published',
                        CourierEducationContent::STATUS_ARCHIVED => 'Archived',
                        default => $state,
                    })
                    ->sortable(),

                TextColumn::make('author.name')
                    ->label('Penulis')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('published_at')
                    ->label('Tanggal Publikasi')
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable()
                    ->placeholder('-'),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label('Diupdate')
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        CourierEducationContent::STATUS_DRAFT => 'Draft',
                        CourierEducationContent::STATUS_PUBLISHED => 'Published',
                        CourierEducationContent::STATUS_ARCHIVED => 'Archived',
                    ])
                    ->native(false),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
