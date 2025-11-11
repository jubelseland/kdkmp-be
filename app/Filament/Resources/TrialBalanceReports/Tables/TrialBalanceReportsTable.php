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
                    ->money('IDR')
                    ->alignEnd()
                    ->sortable()
                    ->placeholder('-'),
                TextColumn::make('credit')
                    ->label('Kredit')
                    ->money('IDR')
                    ->alignEnd()
                    ->sortable()
                    ->placeholder('-'),
            ])
            ->paginated(false)
            ->defaultSort('code');
    }
}
