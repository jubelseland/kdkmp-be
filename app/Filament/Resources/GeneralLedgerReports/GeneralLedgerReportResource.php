<?php

namespace App\Filament\Resources\GeneralLedgerReports;

use App\Filament\Resources\GeneralLedgerReports\Pages\ListGeneralLedgerReports;
use App\Models\ChartOfAccount;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class GeneralLedgerReportResource extends Resource
{
    protected static ?string $model = ChartOfAccount::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $navigationLabel = 'Buku Besar';

    protected static ?string $pluralModelLabel = 'Buku Besar';

    protected static string | UnitEnum | null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 3;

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
                TextColumn::make('total_debit')
                    ->label('Total Debit')
                    ->money('IDR')
                    ->alignEnd()
                    ->placeholder('-'),
                TextColumn::make('total_credit')
                    ->label('Total Kredit')
                    ->money('IDR')
                    ->alignEnd()
                    ->placeholder('-'),
                TextColumn::make('balance')
                    ->label('Saldo')
                    ->money('IDR')
                    ->alignEnd()
                    ->state(function ($record) {
                        $debit = $record->total_debit ?? 0;
                        $credit = $record->total_credit ?? 0;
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
            'index' => ListGeneralLedgerReports::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
