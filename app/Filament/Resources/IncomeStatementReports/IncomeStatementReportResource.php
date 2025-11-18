<?php

namespace App\Filament\Resources\IncomeStatementReports;

use App\Filament\Resources\IncomeStatementReports\Pages\ListIncomeStatementReports;
use App\Models\ChartOfAccount;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use UnitEnum;

class IncomeStatementReportResource extends Resource
{
    protected static ?string $model = ChartOfAccount::class;

    protected static bool $isScopedToTenant = false;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?string $navigationLabel = 'Laporan PHU';

    protected static ?string $pluralModelLabel = 'Laporan Perhitungan Hasil Usaha';

    protected static string | UnitEnum | null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 5;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('category')
                    ->label('Kategori')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Pendapatan' => 'success',
                        'HPP' => 'warning',
                        'Beban' => 'danger',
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
                TextColumn::make('debit')
                    ->label('Debit')
                    ->money('IDR')
                    ->alignEnd()
                    ->placeholder('-'),
                TextColumn::make('credit')
                    ->label('Kredit')
                    ->money('IDR')
                    ->alignEnd()
                    ->placeholder('-'),
                TextColumn::make('amount')
                    ->label('Jumlah')
                    ->money('IDR')
                    ->alignEnd()
                    ->state(function ($record) {
                        $debit = $record->debit ?? 0;
                        $credit = $record->credit ?? 0;
                        return abs($credit - $debit);
                    })
                    ->color(fn ($record): string =>
                        $record->category === 'Pendapatan' ? 'success' :
                        ($record->category === 'Beban' ? 'danger' : 'warning')
                    ),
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
            ->defaultGroup('category');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIncomeStatementReports::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
