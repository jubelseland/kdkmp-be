<?php

namespace App\Filament\Superadmin\Resources\SimkopdesOutboxes\Tables;

use App\Models\Cooperative;
use App\Models\SavingTransaction;
use App\Models\SimkopdesOutbox;
use App\Services\Simkopdes\SimkopdesOutboxService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $needle = mb_strtolower($search);
                        $matched = collect([
                            'pending' => ['menunggu', 'pending'],
                            'processing' => ['memproses', 'processing'],
                            'sent' => ['berhasil', 'sent', 'sukses'],
                            'failed' => ['gagal', 'failed'],
                        ])
                            ->filter(fn (array $keywords): bool => collect($keywords)->contains(
                                fn (string $keyword): bool => str_contains($needle, $keyword) || str_contains($keyword, $needle),
                            ))
                            ->keys()
                            ->all();

                        if ($matched === []) {
                            return $query;
                        }

                        return $query->orWhereIn('status', $matched);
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
                TextColumn::make('cooperative_label')
                    ->label('Koperasi')
                    ->state(fn (SimkopdesOutbox $record): ?string => $record->cooperativeLabel())
                    ->placeholder('-')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->orWhere(function (Builder $query) use ($search): void {
                            $query->whereHasMorph(
                                'related',
                                [Cooperative::class],
                                fn (Builder $cooperativeQuery) => $cooperativeQuery
                                    ->where('name', 'like', "%{$search}%")
                                    ->orWhere('nik', 'like', "%{$search}%"),
                            )->orWhereHasMorph(
                                'related',
                                [SavingTransaction::class],
                                fn (Builder $transactionQuery) => $transactionQuery->whereHas(
                                    'cooperative',
                                    fn (Builder $cooperativeQuery) => $cooperativeQuery
                                        ->where('name', 'like', "%{$search}%")
                                        ->orWhere('nik', 'like', "%{$search}%"),
                                ),
                            );
                        });
                    }),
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
                    ->visible(fn (SimkopdesOutbox $record): bool => $record->status !== 'processing' && ! $record->isPartnershipAttempt())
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
