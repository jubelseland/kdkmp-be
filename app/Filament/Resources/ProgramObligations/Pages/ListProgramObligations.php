<?php

namespace App\Filament\Resources\ProgramObligations\Pages;

use App\Exports\ProgramTabungan\ProgramObligationExport;
use App\Filament\Resources\ProgramObligations\ProgramObligationResource;
use App\Filament\Resources\ProgramObligations\Widgets\ProgramObligationStats;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;

class ListProgramObligations extends ListRecords
{
    protected static string $resource = ProgramObligationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('primary')
                ->form([
                    Section::make('Filter Periode')
                        ->description('Pilih periode untuk export jadwal tagihan')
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
                                ->maxDate(fn (Get $get) => $get('end_date') ?: now())
                                ->visible(fn (Get $get) => $get('period') === 'custom')
                                ->reactive(),

                            DatePicker::make('end_date')
                                ->label('Tanggal Akhir')
                                ->minDate(fn (Get $get) => $get('start_date'))
                                ->maxDate(now())
                                ->visible(fn (Get $get) => $get('period') === 'custom')
                                ->reactive(),

                            Select::make('status')
                                ->label('Filter Status')
                                ->placeholder('Semua Status')
                                ->options([
                                    'pending' => 'Belum Dibayar',
                                    'paid' => 'Lunas',
                                    'overdue' => 'Terlambat',
                                ])
                                ->native(false)
                                ->multiple()
                                ->helperText('Kosongkan untuk export semua status'),
                        ])
                        ->columns(2),
                ])
                ->modalHeading('Export Jadwal Tagihan')
                ->modalDescription('Pilih periode dan status untuk export data')
                ->action(function (array $data) {
                    $cooperativeId = Filament::getTenant()?->id;

                    // Ambil status
                    $status = null;
                    if (! empty($data['status']) && is_array($data['status'])) {
                        $status = count($data['status']) === 1 ? $data['status'][0] : null;
                    }

                    // Hitung start_date dan end_date berdasarkan periode
                    $period = $data['period'] ?? 'all';
                    $startDate = $data['start_date'] ?? null;
                    $endDate = $data['end_date'] ?? null;

                    if ($period !== 'all' && $period !== 'custom') {
                        $dateRange = $this->getDateRangeFromPeriod($period);
                        $startDate = $dateRange['start'];
                        $endDate = $dateRange['end'];
                    }

                    $filename = 'jadwal-tagihan-'.now()->format('Y-m-d-His').'.xlsx';

                    return Excel::download(
                        new ProgramObligationExport($cooperativeId, $status, $startDate, $endDate),
                        $filename
                    );
                }),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            ProgramObligationStats::class,
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')
                ->icon('heroicon-o-list-bullet')
                ->badge($this->getModel()::count()),

            'pending' => Tab::make('Belum Dibayar')
                ->icon('heroicon-o-clock')
                ->badge($this->getModel()::where('status', 'pending')->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending')),

            'paid' => Tab::make('Lunas')
                ->icon('heroicon-o-check-circle')
                ->badge($this->getModel()::where('status', 'paid')->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'paid')),

            'overdue' => Tab::make('Terlambat')
                ->icon('heroicon-o-exclamation-triangle')
                ->badge($this->getModel()::where('status', 'overdue')->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'overdue')),
        ];
    }

    private function getDateRangeFromPeriod($period): array
    {
        $now = Carbon::now();

        return match ($period) {
            'today' => [
                'start' => $now->format('Y-m-d'),
                'end' => $now->format('Y-m-d'),
            ],
            'this_week' => [
                'start' => $now->startOfWeek()->format('Y-m-d'),
                'end' => $now->endOfWeek()->format('Y-m-d'),
            ],
            'this_month' => [
                'start' => $now->startOfMonth()->format('Y-m-d'),
                'end' => $now->endOfMonth()->format('Y-m-d'),
            ],
            'this_year' => [
                'start' => $now->startOfYear()->format('Y-m-d'),
                'end' => $now->endOfYear()->format('Y-m-d'),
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
            ]
        };
    }
}
