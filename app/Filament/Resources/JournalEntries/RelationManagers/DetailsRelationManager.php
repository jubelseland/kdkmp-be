<?php

namespace App\Filament\Resources\JournalEntries\RelationManagers;

use App\Models\ChartOfAccount;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DetailsRelationManager extends RelationManager
{
    protected static string $relationship = 'details';

    protected static ?string $title = 'Detail Jurnal';

    protected static bool $isLazy = false;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                // 
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('description')
            ->columns([
                TextColumn::make('chartOfAccount.code')
                    ->label('Kode Akun')
                    ->sortable()
                    ->weight('bold')
                    ->color('primary'),

                TextColumn::make('chartOfAccount.name')
                    ->label('Nama Akun')
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('debit_amount')
                    ->label('Debit')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => $state > 0 ? number_format($state, 0, ',', '.') : '0')
                    ->summarize(Sum::make()->money('IDR', decimalPlaces: 0))
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('credit_amount')
                    ->label('Kredit')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => $state > 0 ? number_format($state, 0, ',', '.') : '0')
                    ->summarize(Sum::make()->money('IDR', decimalPlaces: 0))
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('description')
                    ->label('Keterangan')
                    ->wrap()
                    ->limit(50),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                // CreateAction disabled - use main form instead
            ])
            ->recordActions([
                // EditAction disabled - use main form instead
                // DeleteAction disabled - use main form instead
            ])
            ->toolbarActions([
                // Bulk actions disabled
            ])
            ->defaultSort('order', 'asc');
    }
}
