<?php

namespace App\Filament\Resources\JournalEntries\Tables;

use App\Filament\Resources\JournalEntries\Actions\BulkPostJournalEntryAction;
use App\Filament\Resources\JournalEntries\Actions\PostJournalEntryAction;
use App\Filament\Resources\JournalEntries\Actions\ReverseJournalEntryAction;
use App\Filament\Support\JournalSource;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class JournalEntriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('journal_number')
                    ->label('Nomor Jurnal')
                    ->sortable()
                    ->searchable()
                    ->copyable()
                    ->copyMessage('Nomor jurnal berhasil disalin!')
                    ->copyMessageDuration(1500)
                    ->icon('heroicon-o-clipboard-document')
                    ->weight('bold')
                    ->color('primary'),

                TextColumn::make('journal_date')
                    ->label('Tanggal')
                    ->sortable()
                    ->date('d/m/Y'),

                TextColumn::make('description')
                    ->label('Keterangan')
                    ->searchable()
                    ->limit(50),

                TextColumn::make('source')
                    ->label('Asal')
                    ->state(fn (JournalEntry $record, HasTable $livewire): ?string => JournalSource::number($record, $livewire->getTableRecords()))
                    ->description(fn (JournalEntry $record): ?string => JournalSource::label($record))
                    ->url(fn (JournalEntry $record, HasTable $livewire): ?string => JournalSource::url($record, $livewire->getTableRecords()))
                    ->openUrlInNewTab()
                    ->color(fn (JournalEntry $record): ?string => JournalSource::url($record) ? 'primary' : null)
                    ->placeholder('Dibuat manual'),

                TextColumn::make('journal_type')
                    ->label('Tipe')
                    ->sortable()
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'general' => 'Jurnal Umum',
                        'auto' => 'Jurnal Otomatis',
                        'adjusting' => 'Jurnal Penyesuaian',
                        'closing' => 'Jurnal Penutup',
                        'opening_balance' => 'Saldo Awal',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'general' => 'primary',
                        'auto' => 'info',
                        'adjusting' => 'warning',
                        'closing' => 'danger',
                        'opening_balance' => 'info',
                        default => 'gray',
                    }),

                TextColumn::make('status')
                    ->label('Status')
                    ->state(fn (JournalEntry $record): string => $record->display_status)
                    ->sortable()
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'draft' => 'Draft',
                        'posted' => 'Posted',
                        'reversed' => 'Reversed',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'draft' => 'gray',
                        'posted' => 'success',
                        'reversed' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('total_debit')
                    ->label('Total Debit')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => self::sortByTotal($query, 'debit_amount', $direction))
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd(),

                TextColumn::make('total_credit')
                    ->label('Total Kredit')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => self::sortByTotal($query, 'credit_amount', $direction))
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd(),

                IconColumn::make('is_balanced')
                    ->label('Balance')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('danger')
                    ->getStateUsing(fn ($record) => $record->isBalanced())
                    ->tooltip('Total debit harus sama dengan total kredit'),

                TextColumn::make('postedByUser.name')
                    ->label('Posted By')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('posted_at')
                    ->label('Posted At')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('journal_type')
                    ->label('Tipe Jurnal')
                    ->options([
                        'general' => 'Jurnal Umum',
                        'auto' => 'Jurnal Otomatis',
                        'adjusting' => 'Jurnal Penyesuaian',
                        'closing' => 'Jurnal Penutup',
                    ]),

                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'draft' => 'Draft',
                        'posted' => 'Posted',
                        'reversed' => 'Reversed',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'reversed' => $query->reversed(),
                        'draft', 'posted' => $query->where('status', $data['value'])->whereNull('reversed_at'),
                        default => $query,
                    }),

                TrashedFilter::make(),
            ])
            ->defaultSort('journal_date', 'desc')
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    PostJournalEntryAction::make(),
                    ReverseJournalEntryAction::make(),
                    EditAction::make()
                        ->visible(fn ($record) => $record->status === 'draft'),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkPostJournalEntryAction::make(),
                    BulkAction::make('delete')
                        ->label('Hapus')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Hapus Jurnal')
                        ->modalDescription('Apakah Anda yakin ingin menghapus jurnal yang dipilih?')
                        ->action(function ($records) {
                            $cannotDelete = [];
                            $canDelete = [];

                            // Pisahkan records yang bisa dan tidak bisa dihapus
                            foreach ($records as $record) {
                                if ($record->status === 'posted') {
                                    $cannotDelete[] = [
                                        'number' => $record->journal_number,
                                        'reason' => 'sudah di-posting',
                                    ];
                                } else {
                                    $canDelete[] = $record;
                                }
                            }

                            // Tampilkan notifikasi jika ada yang tidak bisa dihapus
                            if (! empty($cannotDelete)) {
                                $details = collect($cannotDelete)->map(function ($item) {
                                    return "• {$item['number']} - {$item['reason']}";
                                })->implode("\n");

                                $message = count($cannotDelete) === 1
                                    ? "Jurnal berikut tidak dapat dihapus:\n\n{$details}"
                                    : "Beberapa jurnal tidak dapat dihapus:\n\n{$details}";

                                Notification::make()
                                    ->title('Gagal Menghapus Jurnal')
                                    ->body($message)
                                    ->danger()
                                    ->send();
                            }

                            // Hapus hanya records yang bisa dihapus
                            if (! empty($canDelete)) {
                                foreach ($canDelete as $record) {
                                    $record->delete();
                                }

                                $successMessage = count($canDelete) === 1
                                    ? '1 jurnal berhasil dihapus'
                                    : count($canDelete).' jurnal berhasil dihapus';

                                Notification::make()
                                    ->title('Berhasil')
                                    ->body($successMessage)
                                    ->success()
                                    ->send();
                            }
                        })
                        ->deselectRecordsAfterCompletion(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    /** Totalnya dihitung dari baris jurnal, bukan kolom di tabel jurnal, jadi urutannya memakai jumlah barisnya. */
    private static function sortByTotal(Builder $query, string $column, string $direction): Builder
    {
        return $query->orderBy(
            JournalEntryDetail::query()
                ->selectRaw("COALESCE(SUM({$column}), 0)")
                ->whereColumn('journal_entry_details.journal_entry_id', 'journal_entries.id'),
            $direction,
        );
    }
}
