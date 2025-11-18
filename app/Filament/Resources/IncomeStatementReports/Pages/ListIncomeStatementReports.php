<?php

namespace App\Filament\Resources\IncomeStatementReports\Pages;

use App\Exports\IncomeStatementExport;
use App\Filament\Resources\IncomeStatementReports\IncomeStatementReportResource;
use App\Models\ChartOfAccount;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class ListIncomeStatementReports extends ListRecords
{
    use HasFiltersForm;

    protected static string $resource = IncomeStatementReportResource::class;

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Filter Laporan')
                    ->description('Pilih periode untuk melihat laporan perhitungan hasil usaha')
                    ->schema([
                        DatePicker::make('start_date')
                            ->label('Tanggal Mulai')
                            ->default(Carbon::now()->startOfMonth())
                            ->maxDate(fn($get) => $get('end_date') ?? Carbon::now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->live(),
                        DatePicker::make('end_date')
                            ->label('Tanggal Akhir')
                            ->default(Carbon::now())
                            ->minDate(fn($get) => $get('start_date'))
                            ->maxDate(Carbon::now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->live(),
                    ])
                    ->columns(2),
            ]);
    }

    protected function getTableQuery(): Builder
    {
        $cooperativeId = filament()->getTenant()?->id;

        // Get filter values from table filters
        $tableFilters = $this->tableFilters;
        $startDate = $tableFilters['date_range']['start_date'] ?? Carbon::now()->startOfMonth()->format('Y-m-d');
        $endDate = $tableFilters['date_range']['end_date'] ?? Carbon::now()->format('Y-m-d');

        return ChartOfAccount::query()
            ->select([
                'chart_of_accounts.id',
                'chart_of_accounts.code',
                'chart_of_accounts.name',
                'chart_of_accounts.category',
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date BETWEEN ? AND ? THEN journal_entry_details.debit_amount ELSE 0 END), 0) as debit'),
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date BETWEEN ? AND ? THEN journal_entry_details.credit_amount ELSE 0 END), 0) as credit'),
            ])
            ->leftJoin('journal_entry_details', 'chart_of_accounts.id', '=', 'journal_entry_details.chart_of_account_id')
            ->leftJoin('journal_entries', function ($join) use ($cooperativeId) {
                $join->on('journal_entry_details.journal_entry_id', '=', 'journal_entries.id')
                    ->where('journal_entries.status', '=', 'posted')
                    ->where('journal_entries.cooperative_id', '=', $cooperativeId);
            })
            ->where('chart_of_accounts.is_active', true)
            ->whereIn('chart_of_accounts.category', ['Pendapatan', 'HPP', 'Beban'])
            ->groupBy('chart_of_accounts.id', 'chart_of_accounts.code', 'chart_of_accounts.name', 'chart_of_accounts.category')
            ->orderByRaw("FIELD(chart_of_accounts.category, 'Pendapatan', 'HPP', 'Beban')")
            ->orderBy('chart_of_accounts.code')
            ->setBindings([$startDate, $endDate, $startDate, $endDate], 'select');
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-table-cells')
                ->color('success')
                ->action('exportToExcel'),
        ];
    }

    public function exportToExcel()
    {
        $cooperativeId = filament()->getTenant()?->id;

        // Get filter values from table filters
        $tableFilters = $this->tableFilters;
        $startDate = $tableFilters['date_range']['start_date'] ?? Carbon::now()->startOfMonth()->format('Y-m-d');
        $endDate = $tableFilters['date_range']['end_date'] ?? Carbon::now()->format('Y-m-d');
        $fileName = 'Laporan_SHU_' . Carbon::parse($startDate)->format('Y-m-d') . '_to_' . Carbon::parse($endDate)->format('Y-m-d') . '.xlsx';

        return Excel::download(
            new IncomeStatementExport($cooperativeId, $startDate, $endDate),
            $fileName
        );
    }
}
