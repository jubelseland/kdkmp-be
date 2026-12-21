<?php

namespace App\Filament\Superadmin\Resources\RatMeetings\Tables;

use App\Enums\RatMeetingStatus;
use App\Models\Cooperative;
use App\Models\RatMeeting;
use Filament\Actions\ViewAction;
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
                TextColumn::make('cooperative.name')
                    ->label('Koperasi')
                    ->description(fn (RatMeeting $record): ?string => $record->cooperative?->village?->district?->name)
                    ->searchable()
                    ->weight('medium'),
                TextColumn::make('title')
                    ->label('Rapat')
                    ->description(fn (RatMeeting $record): string => 'Tahun buku '.$record->fiscal_year)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('meeting_type')
                    ->label('Jenis')
                    ->badge(),
                TextColumn::make('scheduled_at')
                    ->label('Waktu')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('attendance')
                    ->label('Kehadiran')
                    ->state(fn (RatMeeting $record): string => "{$record->present_count} dari {$record->attendees_count} anggota"),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('cooperative_id')
                    ->label('Koperasi')
                    ->options(fn (): array => Cooperative::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(collect(RatMeetingStatus::cases())
                        ->reject(fn (RatMeetingStatus $status): bool => $status === RatMeetingStatus::Draft)
                        ->mapWithKeys(fn (RatMeetingStatus $status): array => [$status->value => $status->getLabel()])
                        ->all()),
                SelectFilter::make('fiscal_year')
                    ->label('Tahun Buku')
                    ->options(fn (): array => RatMeeting::query()->distinct()->orderByDesc('fiscal_year')->pluck('fiscal_year', 'fiscal_year')->all()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
