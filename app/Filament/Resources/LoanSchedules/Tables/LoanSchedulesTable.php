<?php

namespace App\Filament\Resources\LoanSchedules\Tables;

use App\Filament\Resources\LoanSchedules\Actions\BulkMarkAsPaidAction;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\Filter;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Exports\LoanScheduleExporter;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;

class LoanSchedulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('loan.loan_number')
                    ->label('ID Pinjaman')
                    ->sortable()
                    ->searchable()
                    ->copyable(),

                TextColumn::make('loan.member.full_name')
                    ->label('Anggota')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('installment_number')
                    ->label('Angsuran Ke')
                    ->sortable()
                    ->formatStateUsing(fn($state) => "Angsuran ke-{$state}"),

                TextColumn::make('due_date')
                    ->label('Jatuh Tempo')
                    ->date('d M Y')
                    ->sortable()
                    ->color(fn($record) => $record->isOverdue() ? 'danger' : null),

                TextColumn::make('principal_amount')
                    ->label('Pokok')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('interest_amount')
                    ->label('Bunga')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('total_amount')
                    ->label('Total Angsuran')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('paid_amount')
                    ->label('Sudah Dibayar')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('remaining_amount')
                    ->label('Sisa')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->sortable()
                    ->color(fn($state) => $state > 0 ? 'warning' : 'success'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'pending' => 'warning',
                        'paid' => 'success',
                        'overdue' => 'danger',
                        'partial' => 'info',
                        default => 'gray',
                    })
                    ->icon(fn(string $state): string => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'paid' => 'heroicon-o-check-circle',
                        'overdue' => 'heroicon-o-exclamation-triangle',
                        'partial' => 'heroicon-o-minus-circle',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        'pending' => 'Belum Lunas',
                        'paid' => 'Sudah Lunas',
                        'overdue' => 'Terlambat',
                        'partial' => 'Sebagian',
                        default => $state,
                    })
                    ->sortable(),

                TextColumn::make('paid_date')
                    ->label('Tanggal Bayar')
                    ->date('d M Y')
                    ->placeholder('Belum dibayar')
                    ->sortable(),

                TextColumn::make('penalty_fee')
                    ->label('Denda')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->sortable()
                    ->color(fn($state) => $state > 0 ? 'danger' : null),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->searchable()
                    ->preload()
                    ->multiple()
                    ->options([
                        'pending' => 'Belum Lunas',
                        'paid' => 'Sudah Lunas',
                        'overdue' => 'Terlambat',
                        'partial' => 'Sebagian',
                    ]),

                Filter::make('overdue')
                    ->label('Terlambat')
                    ->query(fn(Builder $query): Builder => $query->whereDate('due_date', '<', now()->toDateString())
                        ->where('status', '!=', 'paid')),

                Filter::make('due_today')
                    ->label('Jatuh Tempo Hari Ini')
                    ->query(fn(Builder $query): Builder => $query->whereDate('due_date', now()->toDateString())
                        ->where('status', '!=', 'paid')),
            ])
            ->defaultSort('due_date', 'asc')
            ->recordActions([
                // Tidak ada action karena read-only
            ])
            ->headerActions([
                ExportAction::make()->exporter(LoanScheduleExporter::class)->label('Export Excel')->icon('heroicon-m-arrow-up-tray'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ExportBulkAction::make()->exporter(LoanScheduleExporter::class)->label('Export Excel')->icon('heroicon-m-arrow-up-tray'),
                    BulkMarkAsPaidAction::make(),
                ]),
            ]);
    }
}
