<?php

namespace App\Filament\Resources\CashFlowReports\Pages;

use App\Exports\CashFlowExport;
use App\Filament\Resources\CashFlowReports\CashFlowReportResource;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Maatwebsite\Excel\Facades\Excel;

class ListCashFlowReports extends ListRecords
{
    protected static string $resource = CashFlowReportResource::class;

    #[Url(as: 'dari')]
    public string $filterStartDate = '';

    #[Url(as: 'sampai')]
    public string $filterEndDate = '';

    public function mount(): void
    {
        parent::mount();

        if ($this->filterStartDate === '') {
            $this->filterStartDate = Carbon::now()->startOfYear()->format('Y-m-d');
        }

        if ($this->filterEndDate === '') {
            $this->filterEndDate = Carbon::now()->format('Y-m-d');
        }
    }

    protected function getTableQuery(): Builder
    {
        $cooperativeId = $this->resolveCooperativeId();

        if (! $cooperativeId) {
            return $this->emptyQuery();
        }

        $cashEquivalentIds = ChartOfAccount::forCooperative((int) $cooperativeId)
            ->whereIn('code', ['1101', '1102'])
            ->where('is_active', true)
            ->pluck('id')
            ->all();

        if (empty($cashEquivalentIds)) {
            return $this->emptyQuery();
        }

        $startDate = $this->filterStartDate ?: Carbon::now()->startOfYear()->format('Y-m-d');
        $endDate = $this->filterEndDate ?: Carbon::now()->format('Y-m-d');

        $subQuery = DB::table('journal_entry_details')
            ->select([
                DB::raw('MIN(journal_entry_details.id) as id'),
                'journal_entry_details.journal_entry_id',
                'journal_entries.journal_date',
                'journal_entries.journal_number',
                'journal_entries.description as account_name',
                DB::raw("
                    CASE other_detail_coa.cash_flow_category
                        WHEN 'operating' THEN 'Operasi'
                        WHEN 'investing' THEN 'Investasi'
                        WHEN 'financing' THEN 'Pendanaan'
                        WHEN 'cash_equivalent' THEN 'Kas / Setara Kas'
                        ELSE other_detail_coa.cash_flow_category
                    END as category
                "),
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
            ->groupBy(
                'journal_entry_details.journal_entry_id',
                'other_detail_coa.cash_flow_category',
                'journal_entry_details.debit_amount',
                'journal_entry_details.credit_amount',
                'journal_entries.journal_date',
                'journal_entries.journal_number',
                'journal_entries.description'
            )
            ->orderByRaw("FIELD(other_detail_coa.cash_flow_category, 'operating', 'investing', 'financing')")
            ->orderBy('journal_entries.journal_date')
            ->orderBy('journal_entries.journal_number');

        $model = new class extends Model
        {
            protected $table = 'cash_flow_data';

            public $timestamps = false;
        };

        return $model->newQuery()->fromSub($subQuery, 'cash_flow_data');
    }

    protected function getHeaderWidgets(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('filter_period')
                ->label(fn() => Carbon::parse($this->filterStartDate)->format('d/m/Y') . ' – ' . Carbon::parse($this->filterEndDate)->format('d/m/Y'))
                ->icon('heroicon-o-calendar-days')
                ->color('gray')
                ->schema([
                    DatePicker::make('start_date')
                        ->label('Tanggal Mulai')
                        ->default(fn() => $this->filterStartDate)
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->required(),
                    DatePicker::make('end_date')
                        ->label('Tanggal Akhir')
                        ->default(fn() => $this->filterEndDate)
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->required(),
                ])
                ->modalHeading('Filter Periode Laporan Arus Kas')
                ->modalWidth('md')
                ->action(function (array $data): void {
                    $this->filterStartDate = Carbon::parse($data['start_date'])->format('Y-m-d');
                    $this->filterEndDate = Carbon::parse($data['end_date'])->format('Y-m-d');
                }),

            Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->action('exportToExcel'),
        ];
    }

    public function exportToExcel(): mixed
    {
        $cooperativeId = $this->resolveCooperativeId();
        $startDate = $this->filterStartDate ?: Carbon::now()->startOfYear()->format('Y-m-d');
        $endDate = $this->filterEndDate ?: Carbon::now()->format('Y-m-d');
        $fileName = 'Laporan_Arus_Kas_' . Carbon::parse($startDate)->format('Y-m-d') . '_to_' . Carbon::parse($endDate)->format('Y-m-d') . '.xlsx';

        return Excel::download(
            new CashFlowExport($cooperativeId, $startDate, $endDate),
            $fileName
        );
    }

    private function emptyQuery(): Builder
    {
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

        $model = new class extends Model
        {
            protected $table = 'cash_flow_data';

            public $timestamps = false;
        };

        return $model->newQuery()->fromSub($emptySubQuery, 'cash_flow_data');
    }

    private function resolveCooperativeId(): ?int
    {
        $tenantId = filament()->getTenant()?->getKey();
        if (is_numeric($tenantId)) {
            return (int) $tenantId;
        }

        $userCooperativeId = Auth::user()?->cooperative_id;
        if (is_numeric($userCooperativeId)) {
            return (int) $userCooperativeId;
        }

        $tenantSlug = request()->route('tenant') ?? request()->segment(2);
        if (is_string($tenantSlug) && $tenantSlug !== '') {
            $cooperativeId = Cooperative::query()
                ->where('slug', $tenantSlug)
                ->value('id');

            if (is_numeric($cooperativeId)) {
                return (int) $cooperativeId;
            }
        }

        return null;
    }
}
