<?php

namespace App\Filament\Resources\JournalEntries\Pages;

use App\Exports\JournalEntryExport;
use App\Filament\Resources\JournalEntries\Actions\CreateOpeningBalanceAction;
use App\Filament\Resources\JournalEntries\Actions\GenerateClosingEntriesAction;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Maatwebsite\Excel\Facades\Excel;

class ListJournalEntries extends ListRecords
{
    protected static string $resource = JournalEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Jurnal')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Tambah Jurnal'),
            CreateOpeningBalanceAction::make(),
            GenerateClosingEntriesAction::make(),
            Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-down')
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

                    Select::make('journal_type')
                        ->label('Tipe Jurnal')
                        ->placeholder('Semua Tipe')
                        ->options([
                            'general' => 'Jurnal Umum',
                            'auto' => 'Jurnal Otomatis',
                            'adjusting' => 'Jurnal Penyesuaian',
                            'closing' => 'Jurnal Penutup',
                            'opening_balance' => 'Saldo Awal',
                        ])
                        ->native(false),

                    Select::make('status')
                        ->label('Status')
                        ->placeholder('Semua Status')
                        ->options([
                            'draft' => 'Draft',
                            'posted' => 'Posted',
                            'reversed' => 'Reversed',
                        ])
                        ->native(false),
                ])
                ->modalHeading('Export Jurnal Umum')
                ->modalDescription('Pilih periode dan filter untuk export data jurnal')
                ->action(function (array $data) {
                    $cooperativeId = filament()->getTenant()?->id;

                    $period = $data['period'] ?? 'this_month';
                    $startDate = $data['start_date'] ?? null;
                    $endDate = $data['end_date'] ?? null;

                    if ($period === 'all') {
                        $startDate = '1900-01-01';
                        $endDate = Carbon::now()->format('Y-m-d');
                    } elseif ($period !== 'custom') {
                        $dateRange = $this->getDateRangeFromPeriod($period);
                        $startDate = $dateRange['start'];
                        $endDate = $dateRange['end'];
                    }

                    if (! $startDate || ! $endDate) {
                        throw new \Exception('Tanggal mulai dan tanggal akhir harus diisi.');
                    }

                    $fileName = 'Jurnal_Umum_'.Carbon::parse($startDate)->format('Y-m-d').'_to_'.Carbon::parse($endDate)->format('Y-m-d').'.xlsx';

                    return Excel::download(
                        new JournalEntryExport(
                            cooperativeId: $cooperativeId,
                            startDate: $startDate,
                            endDate: $endDate,
                            journalType: $data['journal_type'] ?? null,
                            status: $data['status'] ?? null,
                        ),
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
