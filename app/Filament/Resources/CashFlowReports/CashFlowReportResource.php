<?php

namespace App\Filament\Resources\CashFlowReports;

use App\Filament\Resources\CashFlowReports\Pages\ListCashFlowReports;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class CashFlowReportResource extends Resource
{
    protected static ?string $model = null;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Laporan Arus Kas';

    protected static ?string $pluralModelLabel = 'Laporan Arus Kas';

    protected static string | UnitEnum | null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 8;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('category')
                    ->label('Kategori')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Operasional' => 'success',
                        'Investasi' => 'warning',
                        'Pendanaan' => 'info',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('account_name')
                    ->label('Nama Akun')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('amount')
                    ->label('Jumlah')
                    ->money('IDR')
                    ->alignEnd()
                    ->color(fn ($state): string => $state < 0 ? 'danger' : 'success'),
            ])
            ->paginated(false)
            ->defaultGroup('category');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCashFlowReports::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
