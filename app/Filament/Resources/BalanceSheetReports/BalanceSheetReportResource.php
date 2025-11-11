<?php

namespace App\Filament\Resources\BalanceSheetReports;

use App\Filament\Resources\BalanceSheetReports\Pages\ListBalanceSheetReports;
use App\Models\ChartOfAccount;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class BalanceSheetReportResource extends Resource
{
    protected static ?string $model = ChartOfAccount::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Laporan Posisi Keuangan';

    protected static ?string $pluralModelLabel = 'Laporan Posisi Keuangan';

    protected static string | UnitEnum | null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 7;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('section')
                    ->label('Bagian')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'ASET' => 'info',
                        'LIABILITAS' => 'warning',
                        'EKUITAS' => 'success',
                        default => 'gray',
                    })
                    ->sortable(),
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
                TextColumn::make('balance')
                    ->label('Saldo')
                    ->money('IDR')
                    ->alignEnd()
                    ->state(function ($record) {
                        $debit = $record->debit ?? 0;
                        $credit = $record->credit ?? 0;
                        $balance = $record->normal_balance === 'debit' ? $debit - $credit : $credit - $debit;
                        return $balance;
                    })
                    ->color(fn ($state): string => $state < 0 ? 'danger' : 'success'),
            ])
            ->paginated(false)
            ->defaultGroup('section');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBalanceSheetReports::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
