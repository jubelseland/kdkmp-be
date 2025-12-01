<?php

namespace App\Filament\Resources\CashFlowReports\Pages;

use App\Exports\CashFlowExport;
use App\Filament\Resources\CashFlowReports\CashFlowReportResource;
use App\Filament\Resources\CashFlowReports\Widgets\CashFlowStatsOverview;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class ListCashFlowReports extends ListRecords
{
    use HasFiltersForm;

    protected static string $resource = CashFlowReportResource::class;

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Filter Laporan')
                    ->description('Pilih periode untuk melihat laporan arus kas')
                    ->schema([
                        DatePicker::make('start_date')
                            ->label('Tanggal Mulai')
                            ->default(Carbon::now()->startOfMonth())
                            ->maxDate(fn($get) => $get('end_date') ?? Carbon::now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->live()
                            ->afterStateUpdated(function () {
                                $this->dispatch('$refresh');
                            }),
                        DatePicker::make('end_date')
                            ->label('Tanggal Akhir')
                            ->default(Carbon::now())
                            ->minDate(fn($get) => $get('start_date'))
                            ->maxDate(Carbon::now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->live()
                            ->afterStateUpdated(function () {
                                $this->dispatch('$refresh');
                            }),
                    ])
                    ->columns(2),
            ]);
    }

    protected function getTableQuery(): Builder
    {
        $cooperativeId = filament()->getTenant()?->id;

        // Get filter values from filters (HasFiltersForm menyimpan di property 'filters')
        $filters = $this->filters ?? [];
        $startDate = $filters['start_date'] ?? Carbon::now()->startOfMonth()->format('Y-m-d');
        $endDate = $filters['end_date'] ?? Carbon::now()->format('Y-m-d');

        // Get Kas (1101) and Bank (1102) accounts - COA is now global, no cooperative_id filter needed
        // Hanya transaksi yang berpasangan dengan Kas atau Bank yang masuk laporan arus kas
        $cashAccount = \App\Models\ChartOfAccount::where('code', '1101')
            ->where('is_active', true)
            ->first();

        $bankAccount = \App\Models\ChartOfAccount::where('code', '1102')
            ->where('is_active', true)
            ->first();

        if (!$cashAccount && !$bankAccount) {
            // Return empty query with same structure as main query
            $emptySubQuery = DB::table('journal_entry_details')
                ->select([
                    DB::raw('NULL as id'),
                    DB::raw('NULL as journal_entry_id'),
                    DB::raw('NULL as journal_date'),
                    DB::raw('NULL as journal_number'),
                    DB::raw('NULL as account_name'),
                    DB::raw('NULL as category'),
                    DB::raw('NULL as cash_amount'),
                ])
                ->whereRaw('1 = 0');

            // Create anonymous model with custom table
            $model = new class extends \Illuminate\Database\Eloquent\Model {
                protected $table = 'cash_flow_data';
                public $timestamps = false;
            };

            return $model->newQuery()->fromSub($emptySubQuery, 'cash_flow_data');
        }

        // Collect cash equivalent account IDs (Kas dan Bank)
        $cashEquivalentIds = [];
        if ($cashAccount) {
            $cashEquivalentIds[] = $cashAccount->id;
        }
        if ($bankAccount) {
            $cashEquivalentIds[] = $bankAccount->id;
        }

        // Query: Focus on Kas/Bank details, then join to non-Kas/Bank details to get category
        // Use subquery to avoid GROUP BY issues with strict mode
        $subQuery = DB::table('journal_entry_details')
            ->select([
                DB::raw('MIN(journal_entry_details.id) as id'),
                'journal_entry_details.journal_entry_id',
                'journal_entries.journal_date',
                'journal_entries.journal_number',
                'journal_entries.description as account_name',
                'other_detail_coa.cash_flow_category as category',
                DB::raw('(journal_entry_details.debit_amount - journal_entry_details.credit_amount) as cash_amount'),
            ])
            ->join('journal_entries', 'journal_entry_details.journal_entry_id', '=', 'journal_entries.id')
            ->join('journal_entry_details as other_detail', function ($join) use ($cashEquivalentIds) {
                $join->on('journal_entry_details.journal_entry_id', '=', 'other_detail.journal_entry_id')
                    ->whereNotIn('other_detail.chart_of_account_id', $cashEquivalentIds);
            })
            ->join('chart_of_accounts as other_detail_coa', 'other_detail.chart_of_account_id', '=', 'other_detail_coa.id')
            ->whereIn('journal_entry_details.chart_of_account_id', $cashEquivalentIds)
            ->where('journal_entries.cooperative_id', $cooperativeId)
            ->where('journal_entries.status', 'posted')
            ->whereBetween('journal_entries.journal_date', [$startDate, $endDate])
            ->whereNotNull('other_detail_coa.cash_flow_category')
            ->groupBy('journal_entry_details.journal_entry_id', 'other_detail_coa.cash_flow_category', 'journal_entry_details.debit_amount', 'journal_entry_details.credit_amount', 'journal_entries.journal_date', 'journal_entries.journal_number', 'journal_entries.description')
            ->orderByRaw("FIELD(other_detail_coa.cash_flow_category, 'Operasional', 'Investasi', 'Pendanaan')")
            ->orderBy('journal_entries.journal_date')
            ->orderBy('journal_entries.journal_number');

        // Wrap in Eloquent query builder for Filament compatibility
        // Use DB::table to avoid Eloquent's default ordering behavior
        $query = DB::table(DB::raw("({$subQuery->toSql()}) as cash_flow_data"))
            ->mergeBindings($subQuery);

        // Convert to Eloquent builder for Filament
        // Create a new model instance with custom table
        $model = new class extends \Illuminate\Database\Eloquent\Model {
            protected $table = 'cash_flow_data';
            public $timestamps = false;
        };

        return $model->newQuery()->fromSub($subQuery, 'cash_flow_data');
    }

    protected function getHeaderWidgets(): array
    {
        // Widget sementara di-hide karena masih ada bug
        return [
            // CashFlowStatsOverview::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->action('exportToExcel'),
        ];
    }

    public function exportToExcel()
    {
        $cooperativeId = filament()->getTenant()?->id;

        // Get filter values from filters (HasFiltersForm menyimpan di property 'filters')
        $filters = $this->filters ?? [];
        $startDate = $filters['start_date'] ?? Carbon::now()->startOfMonth()->format('Y-m-d');
        $endDate = $filters['end_date'] ?? Carbon::now()->format('Y-m-d');
        $fileName = 'Laporan_Arus_Kas_' . Carbon::parse($startDate)->format('Y-m-d') . '_to_' . Carbon::parse($endDate)->format('Y-m-d') . '.xlsx';

        return Excel::download(
            new CashFlowExport($cooperativeId, $startDate, $endDate),
            $fileName
        );
    }
}
