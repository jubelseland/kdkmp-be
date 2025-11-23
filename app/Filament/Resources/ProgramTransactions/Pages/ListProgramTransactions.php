<?php

namespace App\Filament\Resources\ProgramTransactions\Pages;

use App\Exports\ProgramTabungan\ProgramTransactionExport;
use App\Filament\Resources\ProgramTransactions\ProgramTransactionResource;
use App\Filament\Resources\ProgramTransactions\Widgets\ProgramTransactionStats;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Carbon;
use Livewire\Attributes\On;

class ListProgramTransactions extends ListRecords
{
    use HasFiltersForm;

    protected static string $resource = ProgramTransactionResource::class;

    public ?string $filterPeriod = 'all';
    public ?string $filterStartDate = null;
    public ?string $filterEndDate = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('primary')
                ->form([
                    Section::make('Filter Periode')
                        ->description('Pilih periode untuk export transaksi tabungan')
                        ->schema([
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
                                ->default('all')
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
                                ->maxDate(fn(Get $get) => $get('end_date') ?: now())
                                ->visible(fn(Get $get) => $get('period') === 'custom')
                                ->reactive(),

                            DatePicker::make('end_date')
                                ->label('Tanggal Akhir')
                                ->displayFormat('d/m/Y')
                                ->native(false)
                                ->minDate(fn(Get $get) => $get('start_date'))
                                ->maxDate(now())
                                ->visible(fn(Get $get) => $get('period') === 'custom')
                                ->reactive(),

                            Select::make('transaction_type')
                                ->label('Filter Tipe Transaksi')
                                ->placeholder('Semua Tipe')
                                ->options([
                                    'deposit' => 'Setoran',
                                    'withdrawal' => 'Penarikan',
                                    'booking' => 'Booking',
                                    'refund' => 'Refund',
                                ])
                                ->native(false)
                                ->helperText('Kosongkan untuk export semua tipe'),

                            Select::make('confirmation_status')
                                ->label('Filter Status Konfirmasi')
                                ->placeholder('Semua Status')
                                ->options([
                                    'pending' => 'Menunggu',
                                    'confirmed' => 'Disetujui',
                                    'rejected' => 'Ditolak',
                                ])
                                ->native(false)
                                ->helperText('Kosongkan untuk export semua status'),
                        ])
                        ->columns(2),
                ])
                ->modalHeading('Export Transaksi Tabungan')
                ->modalDescription('Pilih periode, tipe, dan status untuk export data')
                ->action(function (array $data) {
                    $cooperativeId = \Filament\Facades\Filament::getTenant()?->id;

                    // Hitung start_date dan end_date berdasarkan periode
                    $period = $data['period'] ?? 'all';
                    $startDate = $data['start_date'] ?? null;
                    $endDate = $data['end_date'] ?? null;

                    if ($period !== 'all' && $period !== 'custom') {
                        $dateRange = $this->getDateRangeFromPeriod($period);
                        $startDate = $dateRange['start'];
                        $endDate = $dateRange['end'];
                    }

                    $filename = 'transaksi-tabungan-' . now()->format('Y-m-d-His') . '.xlsx';

                    return Excel::download(
                        new ProgramTransactionExport(
                            $cooperativeId,
                            $data['transaction_type'] ?? null,
                            $data['confirmation_status'] ?? null,
                            $startDate,
                            $endDate
                        ),
                        $filename
                    );
                }),

            Action::make('filter')
                ->label('Filter Periode')
                ->icon('heroicon-o-funnel')
                ->color('primary')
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
                        ->default($this->filterPeriod)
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
                        ->maxDate(fn(Get $get) => $get('end_date') ?: now())
                        ->default($this->filterStartDate)
                        ->visible(fn(Get $get) => $get('period') === 'custom')
                        ->reactive(),
                    DatePicker::make('end_date')
                        ->label('Tanggal Akhir')
                        ->displayFormat('d/m/Y')
                        ->native(false)
                        ->minDate(fn(Get $get) => $get('start_date'))
                        ->maxDate(now())
                        ->default($this->filterEndDate)
                        ->visible(fn(Get $get) => $get('period') === 'custom')
                        ->reactive(),
                ])
                ->modalHeading('Filter Periode')
                ->modalDescription('Pilih periode untuk melihat statistik transaksi')
                ->action(function (array $data) {
                    $this->filterPeriod = $data['period'] ?? 'all';
                    $this->filterStartDate = $data['start_date'] ?? null;
                    $this->filterEndDate = $data['end_date'] ?? null;

                    // Simpan ke session untuk diakses widget
                    session([
                        'program_transaction_filter_period' => $this->filterPeriod,
                        'program_transaction_filter_start_date' => $this->filterStartDate,
                        'program_transaction_filter_end_date' => $this->filterEndDate,
                    ]);
                }),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            ProgramTransactionStats::class,
        ];
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Filter Periode')
                    ->description('Pilih periode untuk melihat statistik transaksi')
                    ->schema([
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
                            ->default('all')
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
                            ->maxDate(fn(Get $get) => $get('end_date') ?: now())
                            ->visible(fn(Get $get) => $get('period') === 'custom')
                            ->reactive(),

                        DatePicker::make('end_date')
                            ->label('Tanggal Akhir')
                            ->displayFormat('d/m/Y')
                            ->native(false)
                            ->minDate(fn(Get $get) => $get('start_date'))
                            ->maxDate(now())
                            ->visible(fn(Get $get) => $get('period') === 'custom')
                            ->reactive(),
                    ])
                    ->columns(3)
                    ->columnSpanFull(),
            ]);
    }

    private function getDateRangeFromPeriod($period): array
    {
        $now = Carbon::now();

        return match ($period) {
            'today' => [
                'start' => $now->format('Y-m-d'),
                'end' => $now->format('Y-m-d')
            ],
            'this_week' => [
                'start' => $now->startOfWeek()->format('Y-m-d'),
                'end' => $now->endOfWeek()->format('Y-m-d')
            ],
            'this_month' => [
                'start' => $now->startOfMonth()->format('Y-m-d'),
                'end' => $now->endOfMonth()->format('Y-m-d')
            ],
            'this_year' => [
                'start' => $now->startOfYear()->format('Y-m-d'),
                'end' => $now->endOfYear()->format('Y-m-d')
            ],
            'last_month' => [
                'start' => $now->copy()->subMonth()->startOfMonth()->format('Y-m-d'),
                'end' => $now->copy()->subMonth()->endOfMonth()->format('Y-m-d')
            ],
            'last_year' => [
                'start' => $now->copy()->subYear()->startOfYear()->format('Y-m-d'),
                'end' => $now->copy()->subYear()->endOfYear()->format('Y-m-d')
            ],
            default => [
                'start' => null,
                'end' => null
            ]
        };
    }
}
