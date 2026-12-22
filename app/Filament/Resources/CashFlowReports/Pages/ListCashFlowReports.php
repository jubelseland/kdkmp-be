<?php

namespace App\Filament\Resources\CashFlowReports\Pages;

use App\Exports\CashFlowExport;
use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\CashFlowReports\CashFlowReportResource;
use App\Models\Cooperative;
use App\Services\FinancialReportService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Maatwebsite\Excel\Facades\Excel;

class ListCashFlowReports extends ListRecords
{
    use HasHubResourceBreadcrumb;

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
            $this->filterEndDate = Carbon::now()->endOfYear()->format('Y-m-d');
        }
    }

    public function getBreadcrumb(): ?string
    {
        return null;
    }

    public function getHeading(): string
    {
        return 'Laporan Arus Kas';
    }

    public function getSubheading(): ?string
    {
        return 'Periode '.Carbon::parse($this->filterStartDate)->format('d/m/Y').' - '.Carbon::parse($this->filterEndDate)->format('d/m/Y');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            SchemaView::make('filament.resources.cash-flow-reports.statement'),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    /** @return array<string, string> */
    public function getQuickPeriods(): array
    {
        return [
            'this_year' => 'Tahun ini',
            'last_year' => 'Tahun lalu ('.Carbon::now()->subYear()->year.')',
            'this_month' => 'Bulan ini',
            'last_month' => 'Bulan lalu',
        ];
    }

    public function setPeriod(string $period): void
    {
        [$start, $end] = match ($period) {
            'this_year' => [Carbon::now()->startOfYear(), Carbon::now()->endOfYear()],
            'last_year' => [Carbon::now()->subYear()->startOfYear(), Carbon::now()->subYear()->endOfYear()],
            'last_month' => [Carbon::now()->subMonthNoOverflow()->startOfMonth(), Carbon::now()->subMonthNoOverflow()->endOfMonth()],
            default => [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()],
        };

        $this->filterStartDate = $start->format('Y-m-d');
        $this->filterEndDate = $end->format('Y-m-d');
    }

    /**
     * @return array<string, mixed>|null null bila koperasi belum punya akun kas/bank
     */
    public function getStatement(): ?array
    {
        $cooperativeId = $this->resolveCooperativeId();

        if (! $cooperativeId) {
            return null;
        }

        try {
            return app(FinancialReportService::class)->getCashFlowStatement($cooperativeId, $this->filterStartDate, $this->filterEndDate);
        } catch (\Throwable) {
            return null;
        }
    }

    public function formatAmount(float $amount): string
    {
        if (abs($amount) < 0.5) {
            return '-';
        }

        $text = number_format(abs($amount), 0, ',', '.');

        return $amount < 0 ? "({$text})" : $text;
    }

    /** Rincian Buku Besar sebuah akun selama periode laporan. */
    public function ledgerAction(): Action
    {
        return Action::make('ledger')
            ->modalHeading(fn (array $arguments): string => 'Buku Besar - '.($arguments['code'] ?? ''))
            ->modalWidth('6xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->modalContent(fn (array $arguments): View => view('filament.resources.general-ledger-reports.components.ledger-detail-modal', [
                'accountCode' => (string) ($arguments['code'] ?? ''),
                'startDate' => $this->filterStartDate,
                'endDate' => $this->filterEndDate,
            ]));
    }

    protected function getTableQuery(): Builder
    {
        $cooperativeId = $this->resolveCooperativeId();

        if (! $cooperativeId) {
            return $this->emptyQuery();
        }

        $startDate = $this->filterStartDate ?: Carbon::now()->startOfYear()->format('Y-m-d');
        $endDate = $this->filterEndDate ?: Carbon::now()->format('Y-m-d');

        $reportService = app(FinancialReportService::class);

        $subQuery = $reportService
            ->queryCashFlowJournalDetailLines((int) $cooperativeId, $startDate, $endDate)
            ->where('journal_entries.journal_type', '!=', 'opening_balance')
            ->select([
                'jed.id',
                'jed.journal_entry_id',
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
                DB::raw('(jed.debit_amount - jed.credit_amount) as cash_amount'),
                DB::raw("
                    CASE other_detail_coa.cash_flow_category
                        WHEN 'operating' THEN 1
                        WHEN 'investing' THEN 2
                        WHEN 'financing' THEN 3
                        ELSE 4
                    END as category_order
                "),
            ]);

        $model = new class extends Model
        {
            protected $table = 'cash_flow_data';

            public $timestamps = false;
        };

        // Urutan dipasang di query luar (bukan di subquery) agar bisa dipaginasi dan tetap stabil.
        return $model->newQuery()
            ->fromSub($subQuery, 'cash_flow_data')
            ->orderBy('category_order')
            ->orderBy('journal_date')
            ->orderBy('journal_number')
            ->orderBy('id');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Ekspor Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Ekspor Laporan Arus Kas')
                ->modalDescription(fn (): string => 'Periode '.Carbon::parse($this->filterStartDate)->format('d/m/Y').' sampai '.Carbon::parse($this->filterEndDate)->format('d/m/Y').', sesuai pilihan di halaman ini.')
                ->modalSubmitActionLabel('Unduh')
                ->action(fn () => $this->exportToExcel()),
        ];
    }

    public function exportToExcel(): mixed
    {
        $cooperativeId = $this->resolveCooperativeId();
        $startDate = $this->filterStartDate ?: Carbon::now()->startOfYear()->format('Y-m-d');
        $endDate = $this->filterEndDate ?: Carbon::now()->format('Y-m-d');
        $fileName = 'Laporan_Arus_Kas_'.Carbon::parse($startDate)->format('Y-m-d').'_to_'.Carbon::parse($endDate)->format('Y-m-d').'.xlsx';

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
