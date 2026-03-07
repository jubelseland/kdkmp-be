<?php

namespace App\Filament\Resources\PosTransactions\Pages;

use App\Exports\PosTransactionExport;
use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Filament\Resources\PosTransactions\Widgets\PosTransactionSummary;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Maatwebsite\Excel\Facades\Excel;

class ListPosTransactions extends ListRecords
{
    protected static string $resource = PosTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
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

                    Select::make('status')
                        ->label('Filter Status')
                        ->placeholder('Semua Status')
                        ->options([
                            'completed' => 'Selesai',
                            'cancelled' => 'Dibatalkan',
                            'refunded' => 'Dikembalikan',
                        ])
                        ->native(false)
                        ->helperText('Kosongkan untuk export semua status'),
                ])
                ->modalHeading('Export Transaksi POS')
                ->modalDescription('Pilih filter periode dan status untuk export data transaksi POS')
                ->action(function (array $data) {
                    $cooperativeId = \Filament\Facades\Filament::getTenant()?->id;

                    $period = $data['period'] ?? 'all';
                    $startDate = $data['start_date'] ?? null;
                    $endDate = $data['end_date'] ?? null;

                    if ($period !== 'all' && $period !== 'custom') {
                        $dateRange = $this->getDateRangeFromPeriod($period);
                        $startDate = $dateRange['start'];
                        $endDate = $dateRange['end'];
                    } elseif ($period === 'custom') {
                        $startDate = $startDate ? Carbon::parse($startDate)->format('Y-m-d') : null;
                        $endDate = $endDate ? Carbon::parse($endDate)->format('Y-m-d') : null;
                    }

                    $filename = 'laporan-transaksi-pos-' . now()->format('Y-m-d-His') . '.xlsx';

                    return Excel::download(
                        new PosTransactionExport(
                            $cooperativeId,
                            $data['status'] ?? null,
                            $startDate,
                            $endDate
                        ),
                        $filename
                    );
                }),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            PosTransactionSummary::class,
        ];
    }

    protected function getDateRangeFromPeriod(string $period): array
    {
        $now = Carbon::now();

        return match ($period) {
            'today' => [
                'start' => $now->format('Y-m-d'),
                'end' => $now->format('Y-m-d'),
            ],
            'this_week' => [
                'start' => $now->copy()->startOfWeek()->format('Y-m-d'),
                'end' => $now->copy()->endOfWeek()->format('Y-m-d'),
            ],
            'this_month' => [
                'start' => $now->copy()->startOfMonth()->format('Y-m-d'),
                'end' => $now->copy()->endOfMonth()->format('Y-m-d'),
            ],
            'this_year' => [
                'start' => $now->copy()->startOfYear()->format('Y-m-d'),
                'end' => $now->copy()->endOfYear()->format('Y-m-d'),
            ],
            'last_month' => [
                'start' => $now->copy()->subMonth()->startOfMonth()->format('Y-m-d'),
                'end' => $now->copy()->subMonth()->endOfMonth()->format('Y-m-d'),
            ],
            'last_year' => [
                'start' => $now->copy()->subYear()->startOfYear()->format('Y-m-d'),
                'end' => $now->copy()->subYear()->endOfYear()->format('Y-m-d'),
            ],
            default => [
                'start' => null,
                'end' => null,
            ],
        };
    }
}
