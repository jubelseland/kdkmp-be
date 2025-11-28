<?php

namespace App\Filament\Resources\TrialBalanceReports\Tables;

use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Table;

class TrialBalanceReportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('row_number')
                    ->label('No')
                    ->rowIndex()
                    ->alignCenter(),
                TextColumn::make('code')
                    ->label('Kode Akun')
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),
                TextColumn::make('name')
                    ->label('Nama Akun')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('debit')
                    ->label('Debit')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(
                        Summarizer::make()
                            ->label('Total Debit')
                            ->money('IDR', decimalPlaces: 0)
                            ->using(function ($query) {
                                // Calculate total from records
                                $records = $query->get();
                                $total = 0;
                                foreach ($records as $record) {
                                    $totalDebit = $record->total_debit ?? 0;
                                    $totalCredit = $record->total_credit ?? 0;
                                    $normalBalance = $record->normal_balance ?? 'debit';

                                    if ($normalBalance === 'debit') {
                                        $balance = $totalDebit - $totalCredit;
                                        if ($balance > 0.01) {
                                            $total += $balance;
                                        }
                                    } else {
                                        // Normal balance credit, but if negative, show in debit
                                        $balance = $totalCredit - $totalDebit;
                                        if ($balance < -0.01) {
                                            $total += abs($balance);
                                        }
                                    }
                                }
                                return $total;
                            })
                    )
                    ->alignEnd()
                    ->sortable(false) // Disable sorting karena dihitung secara dinamis
                    ->state(function ($record) {
                        $totalDebit = $record->total_debit ?? 0;
                        $totalCredit = $record->total_credit ?? 0;
                        $normalBalance = $record->normal_balance ?? 'debit';

                        // Calculate balance based on normal balance
                        if ($normalBalance === 'debit') {
                            $balance = $totalDebit - $totalCredit;
                            return $balance > 0.01 ? $balance : null;
                        } else {
                            // Normal balance credit, but if negative, show in debit
                            $balance = $totalCredit - $totalDebit;
                            return $balance < -0.01 ? abs($balance) : null;
                        }
                    })
                    ->placeholder('-'),
                TextColumn::make('credit')
                    ->label('Kredit')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(
                        Summarizer::make()
                            ->label('Total Kredit')
                            ->money('IDR', decimalPlaces: 0)
                            ->using(function ($query) {
                                // Calculate total from records
                                $records = $query->get();
                                $total = 0;
                                foreach ($records as $record) {
                                    $totalDebit = $record->total_debit ?? 0;
                                    $totalCredit = $record->total_credit ?? 0;
                                    $normalBalance = $record->normal_balance ?? 'debit';

                                    if ($normalBalance === 'credit') {
                                        $balance = $totalCredit - $totalDebit;
                                        if ($balance > 0.01) {
                                            $total += $balance;
                                        }
                                    } else {
                                        // Normal balance debit, but if negative, show in credit
                                        $balance = $totalDebit - $totalCredit;
                                        if ($balance < -0.01) {
                                            $total += abs($balance);
                                        }
                                    }
                                }
                                return $total;
                            })
                    )
                    ->alignEnd()
                    ->sortable(false) // Disable sorting karena dihitung secara dinamis
                    ->state(function ($record) {
                        $totalDebit = $record->total_debit ?? 0;
                        $totalCredit = $record->total_credit ?? 0;
                        $normalBalance = $record->normal_balance ?? 'debit';

                        // Calculate balance based on normal balance
                        if ($normalBalance === 'credit') {
                            $balance = $totalCredit - $totalDebit;
                            return $balance > 0.01 ? $balance : null;
                        } else {
                            // Normal balance debit, but if negative, show in credit
                            $balance = $totalDebit - $totalCredit;
                            return $balance < -0.01 ? abs($balance) : null;
                        }
                    })
                    ->placeholder('-'),
            ])
            ->filters([
                Filter::make('date_range')
                    ->form([
                        DatePicker::make('start_date')
                            ->label('Tanggal Mulai')
                            ->default(Carbon::now()->startOfMonth())
                            ->maxDate(fn($get) => $get('end_date') ?? Carbon::now()),
                        DatePicker::make('end_date')
                            ->label('Tanggal Akhir')
                            ->default(Carbon::now())
                            ->minDate(fn($get) => $get('start_date'))
                            ->maxDate(Carbon::now()),
                    ])
                    ->indicateUsing(function (array $data): ?string {
                        if (!$data['start_date'] && !$data['end_date']) {
                            return null;
                        }

                        $start = $data['start_date'] ? Carbon::parse($data['start_date'])->format('d/m/Y') : '-';
                        $end = $data['end_date'] ? Carbon::parse($data['end_date'])->format('d/m/Y') : '-';

                        return "Periode: {$start} - {$end} (Neraca Saldo per {$end})";
                    })
                    ->columnSpan(2),
            ])
            ->paginated(false)
            ->defaultSort('code')
            ->deferLoading()
            ->emptyStateHeading('Tidak ada data neraca saldo')
            ->emptyStateDescription('Pilih tanggal untuk melihat neraca saldo');
    }
}
