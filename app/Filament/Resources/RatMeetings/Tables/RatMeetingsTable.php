<?php

namespace App\Filament\Resources\RatMeetings\Tables;

use App\Enums\RatMeetingStatus;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class RatMeetingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('scheduled_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label('Nama Rapat')
                    ->searchable(),
                TextColumn::make('fiscal_year')
                    ->label('Tahun Buku')
                    ->badge()
                    ->sortable(),
                TextColumn::make('meeting_type')
                    ->label('Jenis')
                    ->badge(),
                TextColumn::make('scheduled_at')
                    ->label('Waktu')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('mode')
                    ->label('Pelaksanaan'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('announced_at')
                    ->label('Diumumkan')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(RatMeetingStatus::class),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
