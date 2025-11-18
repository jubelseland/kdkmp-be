<?php

namespace App\Filament\Resources\BalanceSheetReports\Pages;

use App\Exports\BalanceSheetExport;
use App\Filament\Resources\BalanceSheetReports\BalanceSheetReportResource;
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

class ListBalanceSheetReports extends ListRecords
{
    use HasFiltersForm;

    protected static string $resource = BalanceSheetReportResource::class;

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Filter Laporan')
                    ->description('Pilih tanggal untuk melihat laporan posisi keuangan')
                    ->schema([
                        DatePicker::make('report_date')
                            ->label('Tanggal Laporan')
                            ->default(Carbon::now())
                            ->maxDate(Carbon::now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->live(),
                    ])
                    ->columns(1),
            ]);
    }

    protected function getTableQuery(): Builder
    {
        $cooperativeId = filament()->getTenant()?->id;

        // Get filter values from table filters
        $tableFilters = $this->tableFilters;
        $reportDate = $tableFilters['report_date']['report_date'] ?? Carbon::now()->format('Y-m-d');

        return ChartOfAccount::query()
            ->select([
                'chart_of_accounts.id',
                'chart_of_accounts.code',
                'chart_of_accounts.name',
                'chart_of_accounts.category',
                'chart_of_accounts.normal_balance',
                DB::raw("CASE
                    WHEN chart_of_accounts.category IN ('Aset Lancar', 'Aset Tetap') THEN 'ASET'
                    WHEN chart_of_accounts.category IN ('Kewajiban Jk Pendek', 'Kewajiban Jk Panjang') THEN 'LIABILITAS'
                    WHEN chart_of_accounts.category = 'Modal' THEN 'EKUITAS'
                    ELSE 'LAINNYA'
                END as section"),
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date <= ? THEN journal_entry_details.debit_amount ELSE 0 END), 0) as debit'),
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date <= ? THEN journal_entry_details.credit_amount ELSE 0 END), 0) as credit'),
            ])
            ->leftJoin('journal_entry_details', 'chart_of_accounts.id', '=', 'journal_entry_details.chart_of_account_id')
            ->leftJoin('journal_entries', function ($join) use ($cooperativeId) {
                $join->on('journal_entry_details.journal_entry_id', '=', 'journal_entries.id')
                    ->where('journal_entries.status', '=', 'posted')
                    ->where('journal_entries.cooperative_id', '=', $cooperativeId);
            })
            ->where('chart_of_accounts.is_active', true)
            ->whereIn('chart_of_accounts.category', ['Aset Lancar', 'Aset Tetap', 'Kewajiban Jk Pendek', 'Kewajiban Jk Panjang', 'Modal'])
            ->groupBy('chart_of_accounts.id', 'chart_of_accounts.code', 'chart_of_accounts.name', 'chart_of_accounts.category', 'chart_of_accounts.normal_balance')
            ->orderByRaw("FIELD(section, 'ASET', 'LIABILITAS', 'EKUITAS')")
            ->orderBy('chart_of_accounts.code')
            ->setBindings([$reportDate, $reportDate], 'select');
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
        $reportDate = $tableFilters['report_date']['report_date'] ?? Carbon::now()->format('Y-m-d');
        $fileName = 'Laporan_Posisi_Keuangan_' . Carbon::parse($reportDate)->format('Y-m-d') . '.xlsx';

        return Excel::download(
            new BalanceSheetExport($cooperativeId, $reportDate),
            $fileName
        );
    }
}
