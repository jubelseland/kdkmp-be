<?php

namespace App\Filament\Resources\SavingTypes\Tables;

use App\Filament\Resources\SavingTypes\Actions\BackfillSavingAccountsAction;
use App\Models\SavingType;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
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
                    ->sortable()
                    ->searchable(),
                TextColumn::make('code')
                    ->label('Kode')
                    ->sortable()
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('minimum_amount')
                    ->label('Jumlah Minimum')
                    ->sortable()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                // Wajib, Bisa Ditarik, dan Auto Generate digabung agar tabel muat tanpa digeser.
                TextColumn::make('rules')
                    ->label('Ketentuan')
                    ->state(fn (SavingType $record): array => self::rules($record))
                    ->badge()
                    ->color(fn (string $state): string => match (true) {
                        $state === 'Wajib' => 'warning',
                        str_starts_with($state, 'Tagihan otomatis') => 'info',
                        default => 'gray',
                    }),
                ToggleColumn::make('is_active')
                    ->label('Status'),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                // Hanya ikon agar tabel muat tanpa digeser; labelnya tetap tampil di tooltip dan modal.
                BackfillSavingAccountsAction::make()
                    ->iconButton()
                    ->tooltip('Buat rekening anggota aktif'),
                EditAction::make(),
            ]);
    }

    /**
     * Ketentuan jenis simpanan dalam bentuk lencana ringkas.
     *
     * @return array<int, string>
     */
    private static function rules(SavingType $record): array
    {
        return array_values(array_filter([
            $record->is_mandatory ? 'Wajib' : 'Tidak wajib',
            $record->is_withdrawable ? 'Bisa ditarik' : 'Tidak bisa ditarik',
            $record->counts_for_shu_capital ? null : 'Tidak dihitung Jasa Modal',
            $record->is_auto_generate_monthly
                ? 'Tagihan otomatis'.($record->monthly_due_date ? " tgl {$record->monthly_due_date}" : '')
                : null,
        ]));
    }
}
