<?php

namespace App\Filament\Resources\LoanTypes\Tables;

use App\Filament\Resources\LoanTypes\LoanTypeResource;
use App\Models\LoanType;
use App\Support\CurrencyInputHelper;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class LoanTypesTable
{
    public static function configure(Table $table): Table
    {
        $money = fn (TextColumn $column): TextColumn => $column
            ->sortable()
            ->alignEnd()
            ->prefix('Rp ')
            ->formatStateUsing(fn ($state) => number_format((float) $state, 0, ',', '.'));

        $feeValue = fn (string $typeField): \Closure => function ($state, $record) use ($typeField): string {
            if ($record?->{$typeField} === 'percentage') {
                return CurrencyInputHelper::formatPercent($state).'%';
            }

            return 'Rp '.number_format((float) $state, 0, ',', '.');
        };

        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable()
                    ->description(fn (LoanType $record): ?string => $record->description ? str($record->description)->limit(60)->toString() : null),
                TextColumn::make('code')
                    ->label('Kode')
                    ->searchable()
                    ->sortable(),
                $money(TextColumn::make('min_amount')->label('Jumlah Minimum')),
                $money(TextColumn::make('max_amount')->label('Jumlah Maksimum')),
                TextColumn::make('term_range')
                    ->label('Tenor')
                    ->state(function (LoanType $record): string {
                        if ($record->min_term_months === null && $record->max_term_months === null) {
                            return 'Bebas';
                        }

                        return ($record->min_term_months ?? 1).'–'.($record->max_term_months ?? 60).' bulan';
                    }),
                TextColumn::make('max_savings_multiplier')
                    ->label('Plafon')
                    ->alignEnd()
                    ->placeholder('Tanpa batas')
                    ->formatStateUsing(fn ($state): string => rtrim(rtrim(number_format((float) $state, 2, ',', '.'), '0'), ',').'x simpanan')
                    ->sortable(),
                TextColumn::make('interest_rate')
                    ->label('Bunga Per Bulan')
                    ->sortable()
                    ->alignEnd()
                    ->suffix('%')
                    ->formatStateUsing(fn ($state) => CurrencyInputHelper::formatPercent($state)),
                TextColumn::make('admin_fee')
                    ->label('Biaya Administrasi')
                    ->alignEnd()
                    ->sortable()
                    ->formatStateUsing($feeValue('admin_fee_type'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('provision_fee_value')
                    ->label('Biaya Provisi')
                    ->alignEnd()
                    ->sortable()
                    ->formatStateUsing($feeValue('provision_fee_type'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('other_fee_value')
                    ->label('Biaya Lain-Lain')
                    ->alignEnd()
                    ->sortable()
                    ->formatStateUsing($feeValue('other_fee_type'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('penalty_rate')
                    ->label('Denda Keterlambatan')
                    ->sortable()
                    ->alignEnd()
                    ->suffix('%')
                    ->formatStateUsing(fn ($state) => CurrencyInputHelper::formatPercent($state))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('loans_count')
                    ->label('Pinjaman')
                    ->counts('loans')
                    ->alignEnd()
                    ->sortable()
                    ->tooltip('Jumlah pinjaman yang memakai jenis ini'),
                IconColumn::make('is_active')
                    ->label('Status')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->tooltip(fn (LoanType $record): string => $record->is_active ? 'Aktif' : 'Nonaktif')
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Status')
                    ->placeholder('Semua')
                    ->trueLabel('Aktif')
                    ->falseLabel('Nonaktif'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()
                    ->url(fn (LoanType $record): string => LoanTypeResource::getUrl('edit', ['record' => $record])),
                ActionGroup::make([
                    Action::make('deactivate')
                        ->label('Nonaktifkan')
                        ->icon('heroicon-o-pause-circle')
                        ->color('warning')
                        ->visible(fn (LoanType $record): bool => $record->is_active && ! $record->trashed())
                        ->requiresConfirmation()
                        ->modalHeading('Nonaktifkan Jenis Pinjaman')
                        ->modalDescription(function (LoanType $record): string {
                            $running = $record->loans()->whereIn('status', ['pending', 'approved', 'active', 'defaulted'])->count();

                            return 'Jenis ini tidak akan muncul lagi di pengajuan baru.'
                                .($running > 0 ? " Ada {$running} pinjaman yang masih berjalan atau menunggu; pinjaman tersebut tidak terpengaruh." : '');
                        })
                        ->modalSubmitActionLabel('Nonaktifkan')
                        ->action(function (LoanType $record): void {
                            $record->update(['is_active' => false]);
                            Notification::make()->title('Jenis pinjaman dinonaktifkan')->success()->send();
                        }),
                    Action::make('activate')
                        ->label('Aktifkan')
                        ->icon('heroicon-o-play-circle')
                        ->color('success')
                        ->visible(fn (LoanType $record): bool => ! $record->is_active && ! $record->trashed())
                        ->action(function (LoanType $record): void {
                            $record->update(['is_active' => true]);
                            Notification::make()->title('Jenis pinjaman diaktifkan')->success()->send();
                        }),
                    DeleteAction::make()
                        ->visible(fn (LoanType $record): bool => ! $record->trashed() && ! $record->isDeletionLocked())
                        ->modalDescription('Jenis pinjaman yang belum pernah dipakai akan dihapus. Kodenya bisa dipakai lagi (data lama dipulihkan).'),
                    RestoreAction::make(),
                ]),
            ]);
    }
}
