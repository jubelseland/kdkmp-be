<?php

namespace App\Filament\Resources\ProgramObligations\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProgramObligationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('period_label')
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'programAccount.member',
                'programAccount.programPackage',
            ]))
            ->columns([
                TextColumn::make('programAccount.account_number')
                    ->label('Nomor Rekening')
                    ->sortable()
                    ->searchable()
                    ->copyable()
                    ->weight('bold'),

                TextColumn::make('programAccount.member.full_name')
                    ->label('Anggota')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('programAccount.programPackage.name')
                    ->label('Paket Program')
                    ->sortable()
                    ->searchable()
                    ->limit(30),

                TextColumn::make('installment_number')
                    ->label('Angsuran ke-')
                    ->weight('bold')
                    ->color('primary')
                    ->formatStateUsing(fn ($state) => "Angsuran ke-{$state}")
                    ->sortable()
                    ->searchable(false),

                TextColumn::make('period_label')
                    ->label('Periode')
                    ->weight('bold')
                    ->state(fn ($record) => $record->period_label)
                    ->sortable(['period_year', 'period_month'])
                    ->searchable(false),

                TextColumn::make('obligated_amount')
                    ->label('Jumlah Tagihan')
                    ->money('IDR', decimalPlaces: 0)
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('paid_amount')
                    ->label('Sudah Dibayar')
                    ->money('IDR', decimalPlaces: 0)
                    ->color('success')
                    ->sortable(),

                TextColumn::make('remaining_amount')
                    ->label('Sisa Tagihan')
                    ->money('IDR', decimalPlaces: 0)
                    ->color('warning')
                    ->sortable(),

                TextColumn::make('due_date')
                    ->label('Jatuh Tempo')
                    ->date('d M Y')
                    ->sortable()
                    ->color(fn ($record) => $record->isOverdue() ? 'danger' : null),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'pending' => 'Belum Dibayar',
                        'paid' => 'Lunas',
                        'overdue' => 'Terlambat',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'pending' => 'warning',
                        'paid' => 'success',
                        'overdue' => 'danger',
                        default => 'gray',
                    })
                    ->icon(fn ($state) => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'paid' => 'heroicon-o-check-circle',
                        'overdue' => 'heroicon-o-exclamation-triangle',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->sortable(),

                TextColumn::make('paid_off_date')
                    ->label('Tanggal Lunas')
                    ->date('d M Y')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
            SelectFilter::make('status')
                    ->label('Status')
                    ->searchable()
                    ->preload()
                    ->multiple()
                    ->options([
                        'pending' => 'Belum Dibayar',
                        'paid' => 'Lunas',
                        'overdue' => 'Terlambat',
                    ]),

            Filter::make('overdue')
                    ->label('Terlambat')
                    ->query(fn (Builder $query): Builder => $query->whereDateBefore('due_date', now()->toDateString())
                        ->where('status', '!=', 'paid')),

            Filter::make('due_today')
                    ->label('Jatuh Tempo Hari Ini')
                    ->query(fn (Builder $query): Builder => $query->whereOnDate('due_date', now()->toDateString())
                        ->where('status', '!=', 'paid')),
        ])
            ->defaultSort('due_date', 'asc')
            ->recordActions([
            // Read-only, tidak ada action
        ]);
    }
}
