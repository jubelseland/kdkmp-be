<?php

namespace App\Filament\Resources\FixedAssets\RelationManagers;

use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Models\DepreciationEntry;
use App\Models\FixedAsset;
use App\Services\DepreciationService;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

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
                    ->formatStateUsing(fn ($state) => match ($state) {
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
                    ->money('IDR', locale: 'id', decimalPlaces: 0)
                    ->alignEnd()
                    ->weight('bold'),

                TextColumn::make('book_value_before')
                    ->label('Nilai Buku Sebelum')
                    ->sortable()
                    ->money('IDR', locale: 'id', decimalPlaces: 0)
                    ->alignEnd(),

                TextColumn::make('book_value_after')
                    ->label('Nilai Buku Sesudah')
                    ->sortable()
                    ->money('IDR', locale: 'id', decimalPlaces: 0)
                    ->alignEnd()
                    ->color('success'),

                TextColumn::make('accumulated_depreciation_after')
                    ->label('Akumulasi Penyusutan')
                    ->sortable()
                    ->money('IDR', locale: 'id', decimalPlaces: 0)
                    ->alignEnd(),

                TextColumn::make('journalEntry.journal_number')
                    ->label('No. Jurnal')
                    ->sortable()
                    ->searchable()
                    ->url(fn ($record) => $record->journalEntry
                        ? JournalEntryResource::getUrl('edit', ['record' => $record->journalEntry])
                        : null)
                    ->openUrlInNewTab()
                    ->color('primary')
                    ->default('—'),
            ])
            ->filters([
                SelectFilter::make('period_year')
                    ->label('Tahun')
                    ->placeholder('Semua tahun')
                    ->options(function () {
                        $years = DepreciationEntry::query()
                            ->where('fixed_asset_id', $this->ownerRecord->id)
                            ->distinct()
                            ->orderBy('period_year', 'desc')
                            ->pluck('period_year')
                            ->mapWithKeys(fn ($year) => [$year => $year]);

                        return $years->toArray();
                    }),
            ])
            ->defaultSort(function (Builder $query): Builder {
                return $query->orderBy('period_year', 'desc')
                    ->orderBy('period_month', 'desc');
            })
            ->recordActions([
                DeleteAction::make()
                    ->label('Hapus')
                    ->requiresConfirmation()
                    ->modalHeading('Hapus riwayat penyusutan')
                    ->modalDescription('Entri ini akan dihapus dari riwayat. Nilai buku dan akumulasi pada aset akan disesuaikan dari sisa riwayat (atau dikembalikan ke harga perolehan jika kosong).')
                    ->visible(fn (): bool => Gate::forUser(Filament::auth()->user())->allows('update', $this->ownerRecord))
                    ->disabled(fn (DepreciationEntry $record): bool => $this->depreciationDeleteBlockedBecauseJournalPosted($record))
                    ->tooltip(fn (DepreciationEntry $record): ?string => $this->depreciationDeleteBlockedBecauseJournalPosted($record)
                        ? 'Hapus atau batalkan posting jurnal penyusutan terlebih dahulu.'
                        : null)
                    ->after(function (): void {
                        if ($this->ownerRecord instanceof FixedAsset) {
                            DepreciationService::refreshFixedAssetBookValues($this->ownerRecord->fresh());
                        }
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Hapus terpilih')
                        ->requiresConfirmation()
                        ->modalHeading('Hapus riwayat penyusutan terpilih')
                        ->modalDescription('Nilai buku aset akan disesuaikan setelah penghapusan.')
                        ->visible(fn (): bool => Gate::forUser(Filament::auth()->user())->allows('update', $this->ownerRecord))
                        ->before(function (Collection $records): void {
                            foreach ($records as $record) {
                                if ($record instanceof DepreciationEntry && $this->depreciationDeleteBlockedBecauseJournalPosted($record)) {
                                    Notification::make()
                                        ->title('Tidak dapat menghapus')
                                        ->body('Salah satu baris masih terhubung ke jurnal penyusutan yang sudah diposting. Batalkan posting atau hapus jurnal draft terlebih dahulu.')
                                        ->danger()
                                        ->send();

                                    throw new Halt;
                                }
                            }
                        })
                        ->after(function (): void {
                            if ($this->ownerRecord instanceof FixedAsset) {
                                DepreciationService::refreshFixedAssetBookValues($this->ownerRecord->fresh());
                            }
                        }),
                ]),
            ])
            ->emptyStateHeading('Belum ada riwayat penyusutan')
            ->emptyStateDescription('Riwayat penyusutan akan muncul setelah proses penyusutan bulanan dijalankan.')
            ->emptyStateIcon('heroicon-o-calendar-days');
    }

    /**
     * Jurnal penyusutan yang masih diposting tidak boleh dihapus tanpa pembalikan/pembatalan posting.
     */
    protected function depreciationDeleteBlockedBecauseJournalPosted(DepreciationEntry $record): bool
    {
        $journal = $record->journalEntry;

        return $journal !== null && $journal->status === 'posted';
    }
}
