<?php

namespace App\Filament\Resources\LoanSchedules\Tables;

use App\Filament\Resources\LoanSchedules\Actions\BulkMarkAsPaidAction;
use App\Models\LoanSchedule;
use Filament\Actions\BulkActionGroup;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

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
                    ->formatStateUsing(fn ($state) => "Angsuran ke-{$state}"),

                TextColumn::make('due_date')
                    ->label('Jatuh Tempo')
                    ->date('d M Y')
                    ->sortable()
                    ->color(fn ($record) => $record->isOverdue() ? 'danger' : null),

                TextColumn::make('principal_amount')
                    ->alignEnd()
                    ->label('Pokok')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('interest_amount')
                    ->alignEnd()
                    ->label('Bunga')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('total_amount')
                    ->alignEnd()
                    ->label('Total Angsuran')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('paid_amount')
                    ->alignEnd()
                    ->label('Sudah Dibayar')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('remaining_amount')
                    ->alignEnd()
                    ->label('Sisa')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable()
                    ->color(fn ($state) => $state > 0 ? 'warning' : 'success'),

                TextColumn::make('amount_due')
                    ->label('Tagihan Saat Ini')
                    ->state(fn (LoanSchedule $record): ?float => $record->status === 'paid' ? null : $record->amount_due)
                    ->placeholder('Lunas')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0, ',', '.'))
                    ->alignEnd()
                    ->weight('bold')
                    ->summarize(
                        Summarizer::make()
                            ->label('Total tagihan')
                            ->using(fn (QueryBuilder $query): float => (float) $query->where('status', '!=', 'paid')->sum(DB::raw('total_amount + penalty_remaining')))
                            ->formatStateUsing(fn ($state): string => 'Rp '.number_format((float) $state, 0, ',', '.')),
                    )
                    ->tooltip(fn (LoanSchedule $record): ?string => (float) $record->penalty_remaining > 0
                        ? 'Termasuk sisa denda Rp '.number_format((float) $record->penalty_remaining, 0, ',', '.')
                        : null),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'paid' => 'success',
                        'overdue' => 'danger',
                        'partial' => 'info',
                        default => 'gray',
                    })
                    ->icon(fn (string $state): string => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'paid' => 'heroicon-o-check-circle',
                        'overdue' => 'heroicon-o-exclamation-triangle',
                        'partial' => 'heroicon-o-minus-circle',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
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
                    ->alignEnd()
                    ->label('Denda')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable()
                    ->color(fn ($state) => $state > 0 ? 'danger' : null),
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
                    ->label('Lewat jatuh tempo (belum lunas)')
                    ->query(fn (Builder $query): Builder => $query->whereDateBefore('due_date', now()->toDateString())
                        ->where('status', '!=', 'paid')),

                Filter::make('due_today')
                    ->label('Jatuh Tempo Hari Ini')
                    ->query(fn (Builder $query): Builder => $query->whereOnDate('due_date', now()->toDateString())
                        ->where('status', '!=', 'paid')),
            ], layout: FiltersLayout::Modal)
            ->defaultSort('due_date', 'asc')
            ->groups([
                Group::make('loan_id')
                    ->label('Anggota / Pinjaman')
                    ->getTitleFromRecordUsing(fn (LoanSchedule $record): string => ($record->loan?->member?->full_name ?? '-').' · '.($record->loan?->loan_number ?? '-'))
                    ->collapsible(),
                Group::make('due_month')
                    ->label('Bulan Jatuh Tempo')
                    ->getKeyFromRecordUsing(fn (LoanSchedule $record): string => $record->due_date?->format('Y-m') ?? '-')
                    ->getTitleFromRecordUsing(fn (LoanSchedule $record): string => $record->due_date?->translatedFormat('F Y') ?? '-')
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query->orderBy('due_date', $direction))
                    ->scopeQueryByKeyUsing(fn (Builder $query, string $key): Builder => $query->whereRaw("DATE_FORMAT(due_date, '%Y-%m') = ?", [$key]))
                    ->groupQueryUsing(fn (QueryBuilder $query): QueryBuilder => $query->groupBy(DB::raw("DATE_FORMAT(due_date, '%Y-%m')")))
                    ->collapsible(),
            ])
            ->recordActions([
                // Tidak ada action karena read-only
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkMarkAsPaidAction::make(),
                ]),
            ]);
    }
}
