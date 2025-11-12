<?php

namespace App\Filament\Resources\TrialBalanceReports\Tables;

use Filament\Tables\Columns\TextColumn;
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
                    ->alignEnd()
                    ->sortable()
                    ->state(function ($record) {
                        $totalDebit = $record->total_debit ?? 0;
                        $totalCredit = $record->total_credit ?? 0;
                        $accountType = $record->account_type;

                        // Untuk akun Aset dan Beban, tampilkan di kolom Debit
                        if (in_array($accountType, ['asset', 'expense'])) {
                            $balance = $totalDebit - $totalCredit;
                            return $balance != 0 ? $balance : null;
                        }

                        return null;
                    })
                    ->formatStateUsing(function ($state) {
                        if ($state === null) {
                            return '-';
                        }

                        $isNegative = $state < 0;
                        $absValue = abs($state);
                        $formatted = 'Rp ' . number_format($absValue, 0, ',', '.');

                        return $isNegative ? "({$formatted})" : $formatted;
                    })
                    ->placeholder('-'),
                TextColumn::make('credit')
                    ->label('Kredit')
                    ->alignEnd()
                    ->sortable()
                    ->state(function ($record) {
                        $totalDebit = $record->total_debit ?? 0;
                        $totalCredit = $record->total_credit ?? 0;
                        $accountType = $record->account_type;

                        // Untuk akun Liabilitas, Ekuitas, dan Pendapatan, tampilkan di kolom Kredit
                        if (in_array($accountType, ['liability', 'equity', 'revenue'])) {
                            $balance = $totalCredit - $totalDebit;
                            return $balance != 0 ? $balance : null;
                        }

                        return null;
                    })
                    ->formatStateUsing(function ($state) {
                        if ($state === null) {
                            return '-';
                        }

                        $isNegative = $state < 0;
                        $absValue = abs($state);
                        $formatted = 'Rp ' . number_format($absValue, 0, ',', '.');

                        return $isNegative ? "({$formatted})" : $formatted;
                    })
                    ->placeholder('-'),
            ])
            ->paginated(false)
            ->defaultSort('code');
    }
}
