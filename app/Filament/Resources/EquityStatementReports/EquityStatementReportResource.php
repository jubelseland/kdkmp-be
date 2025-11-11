<?php

namespace App\Filament\Resources\EquityStatementReports;

use App\Filament\Resources\EquityStatementReports\Pages\ListEquityStatementReports;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class EquityStatementReportResource extends Resource
{
    protected static ?string $model = null;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?string $navigationLabel = 'Laporan Perubahan Ekuitas';

    protected static ?string $pluralModelLabel = 'Laporan Perubahan Ekuitas';

    protected static string | UnitEnum | null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 6;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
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
                    ->label('Penambahan')
                    ->money('IDR')
                    ->alignEnd()
                    ->placeholder('-'),
                TextColumn::make('credit')
                    ->label('Pengurangan')
                    ->money('IDR')
                    ->alignEnd()
                    ->placeholder('-'),
                TextColumn::make('balance')
                    ->label('Saldo')
                    ->money('IDR')
                    ->alignEnd()
                    ->state(function ($record) {
                        $debit = $record->debit ?? 0;
                        $credit = $record->credit ?? 0;
                        $balance = $record->normal_balance === 'debit' ? $debit - $credit : $credit - $debit;
                        return abs($balance);
                    })
                    ->color(fn ($state): string => $state > 0 ? 'success' : 'gray'),
            ])
            ->paginated(false)
            ->defaultSort('code');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEquityStatementReports::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
