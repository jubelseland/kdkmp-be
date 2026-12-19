<?php

namespace App\Filament\Resources\SavingTypes\Tables;

use App\Filament\Resources\SavingTypes\Actions\BackfillSavingAccountsAction;
use App\Filament\Resources\SavingTypes\SavingTypeResource;
use App\Models\SavingType;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class SavingTypesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Jenis Simpanan')
                    ->description(fn (SavingType $record): string => 'Minimum Rp '.number_format((float) $record->minimum_amount, 0, ',', '.'))
                    ->weight('medium')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('code')
                    ->label('Kode')
                    ->sortable()
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                // Dibungkus ke baris baru agar tabel tidak perlu digeser dan nama tetap terlihat.
                TextColumn::make('rules')
                    ->label('Ketentuan')
                    ->state(fn (SavingType $record): array => self::rules($record))
                    ->badge()
                    ->wrap()
                    ->color(fn (string $state): string => match (true) {
                        $state === 'Wajib' => 'warning',
                        str_starts_with($state, 'Tagihan otomatis') => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()
                    ->url(fn (SavingType $record): string => SavingTypeResource::getUrl('edit', ['record' => $record])),
                ActionGroup::make([
                    BackfillSavingAccountsAction::make(),
                    self::toggleActiveAction(),
                ])->tooltip('Aksi lainnya'),
            ]);
    }

    private static function toggleActiveAction(): Action
    {
        return Action::make('toggleActive')
            ->label(fn (SavingType $record): string => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
            ->icon(fn (SavingType $record): string => $record->is_active ? 'heroicon-o-pause-circle' : 'heroicon-o-play-circle')
            ->color(fn (SavingType $record): string => $record->is_active ? 'danger' : 'success')
            ->authorize('update')
            ->visible(fn (SavingType $record): bool => ! $record->trashed())
            ->requiresConfirmation()
            ->modalHeading(fn (SavingType $record): string => ($record->is_active ? 'Nonaktifkan ' : 'Aktifkan ').$record->name.'?')
            ->action(function (SavingType $record): void {
                $record->update(['is_active' => ! $record->is_active]);

                Notification::make()
                    ->title($record->is_active ? 'Jenis simpanan diaktifkan' : 'Jenis simpanan dinonaktifkan')
                    ->success()
                    ->send();
            });
    }

    /**
     * Hanya ketentuan yang menonjol, agar lencana tidak terlalu ramai.
     *
     * @return array<int, string>
     */
    private static function rules(SavingType $record): array
    {
        return array_values(array_filter([
            $record->is_mandatory ? 'Wajib' : null,
            $record->is_withdrawable ? null : 'Tidak bisa ditarik',
            $record->counts_for_shu_capital ? null : 'Tidak dihitung Jasa Modal',
            (float) $record->interest_rate > 0 ? 'Jasa '.(float) $record->interest_rate.'% per tahun' : null,
            $record->is_auto_generate_monthly ? 'Tagihan otomatis' : null,
        ]));
    }
}
