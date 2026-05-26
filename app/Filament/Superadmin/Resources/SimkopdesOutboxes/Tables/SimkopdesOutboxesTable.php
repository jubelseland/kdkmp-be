<?php

namespace App\Filament\Superadmin\Resources\SimkopdesOutboxes\Tables;

use App\Models\SimkopdesOutbox;
use App\Services\Simkopdes\SimkopdesOutboxService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SimkopdesOutboxesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Menunggu',
                        'processing' => 'Memproses',
                        'sent' => 'Berhasil',
                        'failed' => 'Gagal',
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'sent' => 'success',
                        'failed' => 'danger',
                        'processing' => 'info',
                        default => 'warning',
                    })
                    ->sortable(),
                TextColumn::make('http_method')
                    ->label('Method')
                    ->badge()
                    ->sortable(),
                TextColumn::make('endpoint')
                    ->label('Endpoint')
                    ->limit(50)
                    ->tooltip(fn (SimkopdesOutbox $record): string => $record->endpoint)
                    ->searchable(),
                TextColumn::make('related.name')
                    ->label('Koperasi')
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('attempts')
                    ->label('Percobaan')
                    ->sortable(),
                TextColumn::make('last_response_status')
                    ->label('HTTP')
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('last_error')
                    ->label('Error')
                    ->limit(40)
                    ->tooltip(fn (SimkopdesOutbox $record): ?string => $record->last_error)
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('next_attempt_at')
                    ->label('Jadwal Ulang')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending' => 'Menunggu',
                        'processing' => 'Memproses',
                        'sent' => 'Berhasil',
                        'failed' => 'Gagal',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('retry')
                    ->label('Proses ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (SimkopdesOutbox $record): bool => $record->status !== 'processing')
                    ->action(function (SimkopdesOutbox $record, SimkopdesOutboxService $outboxService): void {
                        $outboxService->retry($record);

                        Notification::make()
                            ->title('Antrian dikirim ulang ke worker')
                            ->success()
                            ->send();
                    }),
            ])
            ->poll('10s');
    }
}
