<?php

namespace App\Filament\Resources\ProgramTransactions\Widgets;

use App\Models\ProgramTransaction;
use App\Support\DailyCountSeries;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class ProgramTransactionStats extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;
    use InteractsWithPageFilters;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        // Ambil filter dari Livewire property yang di-share
        $period = $this->getFilterPeriod();
        $startDate = $this->getFilterStartDate();
        $endDate = $this->getFilterEndDate();

        // Jika ada periode yang dipilih, set startDate dan endDate berdasarkan periode
        if ($period !== 'all' && $period !== 'custom') {
            $dateRange = $this->getDateRangeFromPeriod($period);
            $startDate = $dateRange['start'];
            $endDate = $dateRange['end'];
        }

        // Helper function untuk apply filter
        $applyDateFilter = function ($query) use ($startDate, $endDate, $period) {
            if ($period === 'all') {
                return $query;
            }
            if ($startDate) {
                $query->whereDateFrom('transaction_date', $startDate);
            }
            if ($endDate) {
                $query->whereDateUntil('transaction_date', $endDate);
            }

            return $query;
        };

        // Total transaksi
        $totalTransactions = $applyDateFilter(ProgramTransaction::query())->count();

        // Transaksi per status konfirmasi
        $pendingTransactions = $applyDateFilter(ProgramTransaction::where('confirmation_status', 'pending'))->count();
        $confirmedTransactions = $applyDateFilter(ProgramTransaction::where('confirmation_status', 'confirmed'))->count();
        $rejectedTransactions = $applyDateFilter(ProgramTransaction::where('confirmation_status', 'rejected'))->count();

        // Transaksi per tipe
        $totalDeposits = (float) $applyDateFilter(ProgramTransaction::where('transaction_type', 'deposit')
            ->where('confirmation_status', 'confirmed'))->sum('amount');

        $totalWithdrawals = (float) $applyDateFilter(ProgramTransaction::where('transaction_type', 'withdrawal')
            ->where('confirmation_status', 'confirmed'))->sum('amount');

        // Transaksi dalam periode
        $transactionsInPeriod = $applyDateFilter(ProgramTransaction::where('confirmation_status', 'confirmed'))->count();

        $depositsInPeriod = (float) $applyDateFilter(ProgramTransaction::where('transaction_type', 'deposit')
            ->where('confirmation_status', 'confirmed'))->sum('amount');

        // Total pending amount (menunggu konfirmasi) - tidak difilter periode
        $pendingAmount = (float) ProgramTransaction::where('confirmation_status', 'pending')
            ->where('transaction_type', 'deposit')
            ->sum('amount');

        return [
            Stat::make('Total Transaksi', Number::format($totalTransactions))
                ->description('Semua transaksi')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('primary')
                ->chart($this->getTransactionsChart()),

            Stat::make('Menunggu Konfirmasi', Number::format($pendingTransactions))
                ->description('Rp '.Number::format($pendingAmount, 0).' menunggu')
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning'),

            Stat::make('Dikonfirmasi', Number::format($confirmedTransactions))
                ->description('Transaksi yang sudah dikonfirmasi')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),

            Stat::make('Ditolak', Number::format($rejectedTransactions))
                ->description('Transaksi yang ditolak')
                ->descriptionIcon('heroicon-m-x-circle')
                ->color('danger'),

            Stat::make('Total Deposit', 'Rp '.Number::format($totalDeposits, 0))
                ->description('Semua waktu')
                ->descriptionIcon('heroicon-m-arrow-down-circle')
                ->color('success'),

            Stat::make('Total Withdrawal', 'Rp '.Number::format($totalWithdrawals, 0))
                ->description('Semua waktu')
                ->descriptionIcon('heroicon-m-arrow-up-circle')
                ->color('warning'),

            Stat::make('Deposit dalam Periode', 'Rp '.Number::format($depositsInPeriod, 0))
                ->description(Number::format($transactionsInPeriod).' transaksi')
                ->descriptionIcon('heroicon-m-calendar')
                ->color('info'),
        ];
    }

    protected function getTransactionsChart(): array
    {
        // Ambil filter dari Livewire property yang di-share
        $period = $this->getFilterPeriod();
        $startDate = $this->getFilterStartDate();
        $endDate = $this->getFilterEndDate();

        // Jika ada periode yang dipilih, set startDate dan endDate berdasarkan periode
        if ($period !== 'all' && $period !== 'custom') {
            $dateRange = $this->getDateRangeFromPeriod($period);
            $startDate = $dateRange['start'];
            $endDate = $dateRange['end'];
        }

        // 7 hari terakhir transaksi terkonfirmasi (satu query); hari di luar periode filter bernilai 0.
        $chartData = DailyCountSeries::lastDays(
            ProgramTransaction::query()->where('confirmation_status', 'confirmed'),
            'transaction_date',
        );

        if ($period === 'all') {
            return $chartData;
        }

        $firstDay = today()->subDays(count($chartData) - 1);

        foreach ($chartData as $offset => $count) {
            $day = $firstDay->copy()->addDays($offset)->toDateString();

            if (($startDate && $day < $startDate) || ($endDate && $day > $endDate)) {
                $chartData[$offset] = 0;
            }
        }

        return $chartData;
    }

    protected function getFilterPeriod(): string
    {
        // Ambil dari session
        return session('program_transaction_filter_period', 'all');
    }

    protected function getFilterStartDate(): ?string
    {
        // Ambil dari session
        return session('program_transaction_filter_start_date');
    }

    protected function getFilterEndDate(): ?string
    {
        // Ambil dari session
        return session('program_transaction_filter_end_date');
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
