<?php

namespace App\Filament\Resources\JournalFailures\Tables;

use App\Models\JournalFailure;
use App\Services\JournalFailureService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class JournalFailuresTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('kind')
                    ->label('Jenis')
                    ->formatStateUsing(fn (string $state): string => JournalFailure::kindLabels()[$state] ?? $state),
                TextColumn::make('source_label')
                    ->label('Transaksi')
                    ->searchable(),
                TextColumn::make('reason')
                    ->label('Penyebab')
                    ->wrap()
                    ->limit(160),
                TextColumn::make('attempts')
                    ->label('Percobaan')
                    ->alignEnd(),
                TextColumn::make('last_attempted_at')
                    ->label('Terakhir dicoba')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->state(fn (JournalFailure $record): string => $record->isResolved() ? 'Selesai' : ($record->attempts >= JournalFailureService::MAX_AUTOMATIC_ATTEMPTS ? 'Perlu tindakan' : 'Menunggu dicoba ulang'))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Selesai' => 'success',
                        'Perlu tindakan' => 'danger',
                        default => 'warning',
                    })
                    ->description(fn (JournalFailure $record): ?string => $record->resolution_note),
            ])
            ->filters([
                TernaryFilter::make('belum_selesai')
                    ->label('Status')
                    ->placeholder('Semua')
                    ->trueLabel('Belum selesai')
                    ->falseLabel('Sudah selesai')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNull('resolved_at'),
                        false: fn (Builder $query) => $query->whereNotNull('resolved_at'),
                        blank: fn (Builder $query) => $query,
                    )
                    ->default(true),
            ])
            ->recordActions([
                Action::make('retry')
                    ->label('Coba ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->visible(fn (JournalFailure $record): bool => ! $record->isResolved() && (auth()->user()?->can('update', $record) ?? false))
                    ->action(function (JournalFailure $record): void {
                        $done = app(JournalFailureService::class)->retry($record);

                        $done
                            ? Notification::make()->title('Jurnal berhasil dibuat')->success()->send()
                            : Notification::make()->title('Jurnal masih gagal')->body($record->fresh()?->reason)->danger()->send();
                    }),
            ]);
    }
}
