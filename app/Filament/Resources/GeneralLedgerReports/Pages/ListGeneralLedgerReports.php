<?php

namespace App\Filament\Resources\GeneralLedgerReports\Pages;

use App\Exports\GeneralLedgerExport;
use App\Filament\Resources\GeneralLedgerReports\GeneralLedgerReportResource;
use App\Models\ChartOfAccount;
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

class ListGeneralLedgerReports extends ListRecords
{
    use HasFiltersForm;

    protected static string $resource = GeneralLedgerReportResource::class;

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Filter Laporan')
                    ->description('Pilih periode untuk melihat buku besar')
                    ->schema([
                        DatePicker::make('start_date')
                            ->label('Tanggal Mulai')
                            ->default(Carbon::now()->startOfMonth())
                            ->maxDate(fn ($get) => $get('end_date') ?? Carbon::now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->live(),
                        DatePicker::make('end_date')
                            ->label('Tanggal Akhir')
                            ->default(Carbon::now())
                            ->minDate(fn ($get) => $get('start_date'))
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

        // Calculate beginning balance date (day before start_date)
        $beginningDate = Carbon::parse($startDate)->subDay()->format('Y-m-d');

        return ChartOfAccount::query()
            ->forCooperative($cooperativeId)
            ->select([
                'chart_of_accounts.id',
                'chart_of_accounts.code',
                'chart_of_accounts.name',
                'chart_of_accounts.normal_balance',
                // Beginning balance (before start_date)
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date <= ? THEN journal_entry_details.debit_amount ELSE 0 END), 0) as beginning_debit'),
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date <= ? THEN journal_entry_details.credit_amount ELSE 0 END), 0) as beginning_credit'),
                // Period transactions (within date range)
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date BETWEEN ? AND ? THEN journal_entry_details.debit_amount ELSE 0 END), 0) as period_debit'),
                DB::raw('COALESCE(SUM(CASE WHEN journal_entries.journal_date BETWEEN ? AND ? THEN journal_entry_details.credit_amount ELSE 0 END), 0) as period_credit'),
                // Total (beginning + period)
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
            ->groupBy('chart_of_accounts.id', 'chart_of_accounts.code', 'chart_of_accounts.name', 'chart_of_accounts.normal_balance')
            ->orderBy('chart_of_accounts.code')
            ->setBindings([
                $beginningDate, // beginning_debit
                $beginningDate, // beginning_credit
                $startDate,
                $endDate, // period_debit
                $startDate,
                $endDate, // period_credit
                $endDate, // total_debit
                $endDate, // total_credit
            ], 'select');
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
                            'all' => 'Semua Data',
                            'custom' => 'Kustom (Pilih Tanggal)',
                            'today' => 'Hari Ini',
                            'this_week' => 'Minggu Ini',
                            'this_month' => 'Bulan Ini',
                            'this_year' => 'Tahun Ini',
                            'last_month' => 'Bulan Lalu',
                            'last_year' => 'Tahun Lalu',
                        ])
                        ->default('this_month')
                        ->native(false)
                        ->reactive()
                        ->afterStateUpdated(function ($set, $state) {
                            if ($state !== 'custom') {
                                $set('start_date', null);
                                $set('end_date', null);
                            }
                        }),

                    DatePicker::make('start_date')
                        ->label('Tanggal Mulai')
                        ->displayFormat('d/m/Y')
                        ->native(false)
                        ->maxDate(fn (Get $get) => $get('end_date') ?: now())
                        ->maxDate(now())
                        ->visible(fn (Get $get) => $get('period') === 'custom')
                        ->reactive()
                        ->required(fn (Get $get) => $get('period') === 'custom'),

                    DatePicker::make('end_date')
                        ->label('Tanggal Akhir')
                        ->displayFormat('d/m/Y')
                        ->native(false)
                        ->minDate(fn (Get $get) => $get('start_date'))
                        ->maxDate(now())
                        ->visible(fn (Get $get) => $get('period') === 'custom')
                        ->reactive()
                        ->required(fn (Get $get) => $get('period') === 'custom'),
                ])
                ->modalHeading('Export Buku Besar')
                ->modalDescription('Pilih periode untuk export data buku besar')
                ->action(function (array $data) {
                    $cooperativeId = filament()->getTenant()?->id;

                    // Hitung start_date dan end_date berdasarkan periode
                    $period = $data['period'] ?? 'this_month';
                    $startDate = $data['start_date'] ?? null;
                    $endDate = $data['end_date'] ?? null;

                    if ($period === 'all') {
                        // Untuk semua data, gunakan tanggal awal yang sangat lama sampai sekarang
                        $startDate = '1900-01-01';
                        $endDate = Carbon::now()->format('Y-m-d');
                    } elseif ($period !== 'custom') {
                        $dateRange = $this->getDateRangeFromPeriod($period);
                        $startDate = $dateRange['start'];
                        $endDate = $dateRange['end'];
                    }

                    // Validasi: pastikan start_date dan end_date tidak null
                    if (! $startDate || ! $endDate) {
                        throw new \Exception('Tanggal mulai dan tanggal akhir harus diisi.');
                    }

                    $fileName = 'Buku_Besar_'.Carbon::parse($startDate)->format('Y-m-d').'_to_'.Carbon::parse($endDate)->format('Y-m-d').'.xlsx';

                    return Excel::download(
                        new GeneralLedgerExport($cooperativeId, $startDate, $endDate),
                        $fileName
                    );
                }),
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
                'start' => Carbon::now()->startOfMonth()->format('Y-m-d'),
                'end' => Carbon::now()->format('Y-m-d'),
            ],
        };
    }
}
