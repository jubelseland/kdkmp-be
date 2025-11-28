<?php

namespace App\Filament\Resources\FixedAssets\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DepreciationEntriesRelationManager extends RelationManager
{
    protected static string $relationship = 'depreciationEntries';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Riwayat Penyusutan';
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('period_year')
                    ->label('Tahun')
                    ->sortable()
                    ->alignCenter(),

                TextColumn::make('period_month')
                    ->label('Bulan')
                    ->sortable()
                    ->formatStateUsing(fn($state) => match ($state) {
                        1 => 'Januari',
                        2 => 'Februari',
                        3 => 'Maret',
                        4 => 'April',
                        5 => 'Mei',
                        6 => 'Juni',
                        7 => 'Juli',
                        8 => 'Agustus',
                        9 => 'September',
                        10 => 'Oktober',
                        11 => 'November',
                        12 => 'Desember',
                        default => $state,
                    })
                    ->alignCenter(),

                TextColumn::make('depreciation_date')
                    ->label('Tanggal Penyusutan')
                    ->sortable()
                    ->date('d/m/Y')
                    ->alignCenter(),

                TextColumn::make('depreciation_amount')
                    ->label('Jumlah Penyusutan')
                    ->sortable()
                    ->money('IDR', locale: 'id')
                    ->alignEnd()
                    ->weight('bold'),

                TextColumn::make('book_value_before')
                    ->label('Nilai Buku Sebelum')
                    ->sortable()
                    ->money('IDR', locale: 'id')
                    ->alignEnd(),

                TextColumn::make('book_value_after')
                    ->label('Nilai Buku Sesudah')
                    ->sortable()
                    ->money('IDR', locale: 'id')
                    ->alignEnd()
                    ->color('success'),

                TextColumn::make('accumulated_depreciation_after')
                    ->label('Akumulasi Penyusutan')
                    ->sortable()
                    ->money('IDR', locale: 'id')
                    ->alignEnd(),

                TextColumn::make('journalEntry.journal_number')
                    ->label('No. Jurnal')
                    ->sortable()
                    ->searchable()
                    ->url(fn($record) => $record->journalEntry
                        ? \App\Filament\Resources\JournalEntries\JournalEntryResource::getUrl('edit', ['record' => $record->journalEntry])
                        : null)
                    ->openUrlInNewTab()
                    ->color('primary')
                    ->default('—'),
            ])
            ->filters([
                SelectFilter::make('period_year')
                    ->label('Tahun')
                    ->options(function () {
                        $years = \App\Models\DepreciationEntry::query()
                            ->where('fixed_asset_id', $this->ownerRecord->id)
                            ->distinct()
                            ->orderBy('period_year', 'desc')
                            ->pluck('period_year')
                            ->mapWithKeys(fn($year) => [$year => $year]);

                        return $years->toArray();
                    })
                    ->default(now()->year),
            ])
            ->defaultSort(function (Builder $query): Builder {
                return $query->orderBy('period_year', 'desc')
                    ->orderBy('period_month', 'desc');
            })
            ->emptyStateHeading('Belum ada riwayat penyusutan')
            ->emptyStateDescription('Riwayat penyusutan akan muncul setelah proses penyusutan bulanan dijalankan.')
            ->emptyStateIcon('heroicon-o-calendar-days');
    }
}
