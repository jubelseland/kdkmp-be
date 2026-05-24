<?php

namespace App\Filament\Resources\TrialBalanceReports\Pages;

use App\Exports\TrialBalanceExport;
use App\Filament\Resources\TrialBalanceReports\TrialBalanceReportResource;
use App\Filament\Resources\TrialBalanceReports\Widgets\TrialBalanceReport;
use App\Models\ChartOfAccount;
use App\Services\FinancialReportService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class ListTrialBalanceReports extends ListRecords
{
    use HasFiltersForm;

    protected static string $resource = TrialBalanceReportResource::class;

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Filter Laporan')
                    ->description('Pilih tanggal untuk melihat neraca saldo')
                    ->schema([
                        DatePicker::make('report_date')
                            ->label('Tanggal Laporan')
                            ->default(now())
                            ->maxDate(now())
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

        // Get filter values from table filters (prioritas) atau filtersForm (fallback)
        $tableFilters = $this->tableFilters;

        // Try to get from table filter (date_range) first
        $endDateValue = $tableFilters['date_range']['end_date'] ?? null;

        // If not found, try from old report_date filter
        if (! $endDateValue) {
            $reportDateValue = $tableFilters['report_date']['report_date'] ?? $tableFilters['report_date'] ?? null;
            if ($reportDateValue) {
                if (is_array($reportDateValue)) {
                    $endDateValue = $reportDateValue['report_date'] ?? $reportDateValue;
                } else {
                    $endDateValue = $reportDateValue;
                }
            }
        }

        // If still not found, try from filtersForm
        if (! $endDateValue) {
            $endDateValue = $tableFilters['report_date'] ?? null;
        }

        // Parse date - handle string, Carbon, or array
        if (is_array($endDateValue)) {
            $reportDate = $endDateValue['end_date'] ?? $endDateValue['report_date'] ?? $endDateValue ?? Carbon::now()->format('Y-m-d');
        } elseif ($endDateValue instanceof Carbon) {
            $reportDate = $endDateValue->format('Y-m-d');
        } elseif (is_string($endDateValue)) {
            $reportDate = Carbon::parse($endDateValue)->format('Y-m-d');
        } else {
            $reportDate = Carbon::now()->format('Y-m-d');
        }

        return ChartOfAccount::query()
            ->forCooperative($cooperativeId)
            ->select([
                'chart_of_accounts.id',
                'chart_of_accounts.code',
                'chart_of_accounts.name',
                'chart_of_accounts.account_type',
                'chart_of_accounts.normal_balance',
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date <= ? THEN journal_entry_details.debit_amount ELSE 0 END), 0) as total_debit'),
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date <= ? THEN journal_entry_details.credit_amount ELSE 0 END), 0) as total_credit'),
            ])
            ->leftJoin('journal_entry_details', 'chart_of_accounts.id', '=', 'journal_entry_details.chart_of_account_id')
            ->leftJoin('journal_entries', function ($join) use ($cooperativeId) {
                $join->on('journal_entry_details.journal_entry_id', '=', 'journal_entries.id')
                    ->where('journal_entries.status', '=', 'posted')
                    ->where('journal_entries.cooperative_id', '=', $cooperativeId);
            })
            ->where('chart_of_accounts.is_active', true)
            ->groupBy('chart_of_accounts.id', 'chart_of_accounts.code', 'chart_of_accounts.name', 'chart_of_accounts.account_type', 'chart_of_accounts.normal_balance')
            ->orderBy('chart_of_accounts.code')
            ->setBindings([$reportDate, $reportDate], 'select');
    }

    protected function getHeaderWidgets(): array
    {
        return [
            TrialBalanceReport::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->form([
                    Select::make('period')
                        ->label('Pilih Periode')
                        ->placeholder('Pilih salah satu opsi')
                        ->options([
                            'today' => 'Hari Ini',
                            'this_week' => 'Minggu Ini',
                            'this_month' => 'Bulan Ini',
                            'this_year' => 'Tahun Ini',
                            'last_month' => 'Bulan Lalu',
                            'last_year' => 'Tahun Lalu',
                            'custom' => 'Kustom (Pilih Tanggal)',
                        ])
                        ->default('today')
                        ->native(false)
                        ->reactive()
                        ->afterStateUpdated(function ($set, $state) {
                            if ($state !== 'custom') {
                                $set('report_date', null);
                            }
                        }),

                    DatePicker::make('report_date')
                        ->label('Tanggal Laporan')
                        ->default(Carbon::now())
                        ->maxDate(Carbon::now())
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->visible(fn (Get $get) => $get('period') === 'custom')
                        ->reactive()
                        ->required(fn (Get $get) => $get('period') === 'custom'),
                ])
                ->modalHeading('Export Neraca Saldo')
                ->modalDescription('Pilih periode untuk export data neraca saldo')
                ->action(function (array $data) {
                    $cooperativeId = filament()->getTenant()?->id;

                    // Hitung report_date berdasarkan periode
                    $period = $data['period'] ?? 'today';
                    $reportDate = $data['report_date'] ?? null;

                    if ($period === 'custom') {
                        // Gunakan tanggal yang dipilih user
                        if (! $reportDate) {
                            throw new \Exception('Tanggal laporan harus diisi.');
                        }
                        $reportDate = Carbon::parse($reportDate)->format('Y-m-d');
                    } else {
                        // Hitung tanggal berdasarkan periode
                        $dateRange = $this->getDateRangeFromPeriod($period);
                        // Untuk Neraca Saldo, gunakan tanggal akhir sebagai snapshot date
                        $reportDate = $dateRange['end'];
                    }

                    $fileName = 'Neraca_Saldo_'.Carbon::parse($reportDate)->format('Y-m-d').'.xlsx';

                    return Excel::download(
                        new TrialBalanceExport($cooperativeId, $reportDate),
                        $fileName
                    );
                }),
        ];
    }

    public function getTrialBalanceSummary()
    {
        $cooperativeId = filament()->getTenant()?->id;

        // Get filter values from table filters (prioritas) atau filtersForm (fallback)
        $tableFilters = $this->tableFilters;

        // Try to get from table filter (date_range) first
        $endDateValue = $tableFilters['date_range']['end_date'] ?? null;

        // If not found, try from old report_date filter
        if (! $endDateValue) {
            $reportDateValue = $tableFilters['report_date']['report_date'] ?? $tableFilters['report_date'] ?? null;
            if ($reportDateValue) {
                if (is_array($reportDateValue)) {
                    $endDateValue = $reportDateValue['report_date'] ?? $reportDateValue;
                } else {
                    $endDateValue = $reportDateValue;
                }
            }
        }

        // If still not found, try from filtersForm
        if (! $endDateValue) {
            $endDateValue = $tableFilters['report_date'] ?? null;
        }

        // Parse date - handle string, Carbon, or array
        if (is_array($endDateValue)) {
            $reportDate = $endDateValue['end_date'] ?? $endDateValue['report_date'] ?? $endDateValue ?? Carbon::now()->format('Y-m-d');
        } elseif ($endDateValue instanceof Carbon) {
            $reportDate = $endDateValue->format('Y-m-d');
        } elseif (is_string($endDateValue)) {
            $reportDate = Carbon::parse($endDateValue)->format('Y-m-d');
        } else {
            $reportDate = Carbon::now()->format('Y-m-d');
        }

        $service = new FinancialReportService;
        $trialBalance = $service->getTrialBalance($cooperativeId, $reportDate);

        return [
            'total_debit' => $trialBalance['total_debit'],
            'total_credit' => $trialBalance['total_credit'],
            'is_balanced' => $trialBalance['is_balanced'],
            'difference' => abs($trialBalance['total_debit'] - $trialBalance['total_credit']),
        ];
    }

    protected function getDateRangeFromPeriod(string $period): array
    {
        return match ($period) {
            'today' => [
                'start' => Carbon::today()->format('Y-m-d'),
                'end' => Carbon::today()->format('Y-m-d'),
            ],
            'this_week' => [
                'start' => Carbon::now()->startOfWeek()->format('Y-m-d'),
                'end' => Carbon::now()->endOfWeek()->format('Y-m-d'),
            ],
            'this_month' => [
                'start' => Carbon::now()->startOfMonth()->format('Y-m-d'),
                'end' => Carbon::now()->endOfMonth()->format('Y-m-d'),
            ],
            'this_year' => [
                'start' => Carbon::now()->startOfYear()->format('Y-m-d'),
                'end' => Carbon::now()->endOfYear()->format('Y-m-d'),
            ],
            'last_month' => [
                'start' => Carbon::now()->subMonth()->startOfMonth()->format('Y-m-d'),
                'end' => Carbon::now()->subMonth()->endOfMonth()->format('Y-m-d'),
            ],
            'last_year' => [
                'start' => Carbon::now()->subYear()->startOfYear()->format('Y-m-d'),
                'end' => Carbon::now()->subYear()->endOfYear()->format('Y-m-d'),
            ],
            default => [
                'start' => Carbon::today()->format('Y-m-d'),
                'end' => Carbon::today()->format('Y-m-d'),
            ],
        };
    }
}
