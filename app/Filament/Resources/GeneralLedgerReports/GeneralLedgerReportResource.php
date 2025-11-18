<?php

namespace App\Filament\Resources\GeneralLedgerReports;

use App\Filament\Resources\GeneralLedgerReports\Pages\ListGeneralLedgerReports;
use App\Models\ChartOfAccount;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use UnitEnum;

class GeneralLedgerReportResource extends Resource
{
    protected static ?string $model = ChartOfAccount::class;

    protected static bool $isScopedToTenant = false;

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
            ->filters([
                Filter::make('date_range')
                    ->form([
                        DatePicker::make('start_date')
                            ->label('Tanggal Mulai')
                            ->default(Carbon::now()->startOfMonth())
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        DatePicker::make('end_date')
                            ->label('Tanggal Akhir')
                            ->default(Carbon::now())
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ])
                    ->indicateUsing(function (array $data): ?string {
                        if (!$data['start_date'] && !$data['end_date']) {
                            return null;
                        }

                        $start = $data['start_date'] ? Carbon::parse($data['start_date'])->format('d/m/Y') : '-';
                        $end = $data['end_date'] ? Carbon::parse($data['end_date'])->format('d/m/Y') : '-';

                        return "Periode: {$start} - {$end}";
                    })
                    ->columnSpan(2),
            ])
            ->filtersFormColumns(2)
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
