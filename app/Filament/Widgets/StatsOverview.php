<?php

namespace App\Filament\Widgets;

use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Member;
use App\Models\ProgramAccount;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingWithdrawal;
use App\Services\FinancialReportService;
use Filament\Facades\Filament;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class StatsOverview extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;
    use InteractsWithPageFilters;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Ringkasan statistik';

    public function getHeading(): ?string
    {
        return 'Ringkasan statistik';
    }

    protected function getStats(): array
    {
        // Filament tenancy akan otomatis handle filtering

        // Ambil filter dari form
        $startDate = $this->pageFilters['startDate'] ?? null;
        $endDate = $this->pageFilters['endDate'] ?? null;
        $period = $this->pageFilters['period'] ?? null;

        // Jika ada periode yang dipilih, set startDate dan endDate berdasarkan periode
        if ($period) {
            $dateRange = $this->getDateRangeFromPeriod($period);
            $startDate = $dateRange['start'];
            $endDate = $dateRange['end'];
        }

        $cooperativeId = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;

        // Total Anggota (Filament tenancy otomatis filter cooperative_id)
        $totalMembersQuery = Member::query();
        if ($startDate) {
            $totalMembersQuery->whereDateFrom('created_at', $startDate);
        }
        if ($endDate) {
            $totalMembersQuery->whereDateUntil('created_at', $endDate);
        }
        $totalMembers = $totalMembersQuery->count();

        // Anggota baru dalam periode yang dipilih
        $newMembersInPeriod = Member::query();
        if ($startDate) {
            $newMembersInPeriod->whereDateFrom('created_at', $startDate);
        }
        if ($endDate) {
            $newMembersInPeriod->whereDateUntil('created_at', $endDate);
        }
        $newMembersInPeriod = $newMembersInPeriod->count();

        // Total Tabungan (Filament tenancy otomatis filter cooperative_id)
        $totalSavingsQuery = SavingAccount::query();
        if ($startDate) {
            $totalSavingsQuery->whereDateFrom('created_at', $startDate);
        }
        if ($endDate) {
            $totalSavingsQuery->whereDateUntil('created_at', $endDate);
        }
        $totalSavings = $totalSavingsQuery->sum('balance') ?? 0;
        $totalSavingsFormatted = 'Rp '.number_format($totalSavings, 0, ',', '.');

        // Transaksi dalam periode yang dipilih
        $transactionsQuery = SavingTransaction::query();
        if ($startDate) {
            $transactionsQuery->whereDateFrom('created_at', $startDate);
        }
        if ($endDate) {
            $transactionsQuery->whereDateUntil('created_at', $endDate);
        }
        $transactionsInPeriod = $transactionsQuery->count();

        // Transaksi bulan lalu untuk perbandingan (bulan & tahun; dulu hanya bulan sehingga ikut menghitung tahun-tahun sebelumnya)
        $transactionsLastMonth = SavingTransaction::query()
            ->whereInMonthOf('created_at', now()->startOfMonth()->subMonth())->count();

        $transactionGrowth = $transactionsLastMonth > 0 ?
            round((($transactionsInPeriod - $transactionsLastMonth) / $transactionsLastMonth) * 100, 1) : 0;

        // Total Penarikan dalam periode yang dipilih
        $withdrawalsQuery = SavingWithdrawal::query();
        if ($startDate) {
            $withdrawalsQuery->whereDateFrom('created_at', $startDate);
        }
        if ($endDate) {
            $withdrawalsQuery->whereDateUntil('created_at', $endDate);
        }
        $withdrawalsInPeriod = $withdrawalsQuery->sum('amount') ?? 0;
        $withdrawalsFormatted = 'Rp '.number_format($withdrawalsInPeriod, 0, ',', '.');

        // Rata-rata Saldo per Anggota
        $averageBalance = $totalMembers > 0 ? $totalSavings / $totalMembers : 0;
        $averageBalanceFormatted = 'Rp '.number_format($averageBalance, 0, ',', '.');

        // ---- Kartu Pinjaman ----
        $loanBaseQuery = Loan::query();
        if ($cooperativeId) {
            $loanBaseQuery->where('cooperative_id', $cooperativeId);
        }
        if ($startDate) {
            $loanBaseQuery->whereDateFrom('created_at', $startDate);
        }
        if ($endDate) {
            $loanBaseQuery->whereDateUntil('created_at', $endDate);
        }

        $activeLoans = (clone $loanBaseQuery)
            ->where('status', 'active')
            ->count();

        $totalLoanDisbursed = (clone $loanBaseQuery)
            ->whereIn('status', ['active', 'completed'])
            ->sum('amount') ?? 0;
        $totalLoanDisbursedFormatted = 'Rp '.number_format($totalLoanDisbursed, 0, ',', '.');

        $confirmedPaymentsSubQuery = LoanPayment::query()
            ->select('loan_id', DB::raw('COALESCE(SUM(amount), 0) as total_paid'))
            ->where('status', 'confirmed')
            ->groupBy('loan_id');
        if ($cooperativeId) {
            $confirmedPaymentsSubQuery->where('cooperative_id', $cooperativeId);
        }

        $outstandingLoanTotal = (float) (Loan::query()
            ->when($cooperativeId, fn (Builder $query) => $query->where('cooperative_id', $cooperativeId))
            ->when($startDate, fn (Builder $query) => $query->whereDateFrom('created_at', $startDate))
            ->when($endDate, fn (Builder $query) => $query->whereDateUntil('created_at', $endDate))
            ->whereIn('status', ['active', 'defaulted'])
            ->leftJoinSub($confirmedPaymentsSubQuery, 'payment_summary', function ($join) {
                $join->on('loans.id', '=', 'payment_summary.loan_id');
            })
            ->selectRaw('COALESCE(SUM(loans.total_loan_amount - COALESCE(payment_summary.total_paid, 0)), 0) as outstanding_total')
            ->value('outstanding_total') ?? 0);
        $outstandingLoanTotalFormatted = 'Rp '.number_format($outstandingLoanTotal, 0, ',', '.');

        $outstandingBorrowerCount = Loan::query()
            ->when($cooperativeId, fn (Builder $query) => $query->where('cooperative_id', $cooperativeId))
            ->when($startDate, fn (Builder $query) => $query->whereDateFrom('created_at', $startDate))
            ->when($endDate, fn (Builder $query) => $query->whereDateUntil('created_at', $endDate))
            ->whereIn('status', ['active', 'defaulted'])
            ->distinct('member_id')
            ->count('member_id');

        // ---- Kartu Program Tabungan ----
        $runningProgramAccountsQuery = ProgramAccount::query()
            ->when($cooperativeId, fn (Builder $query) => $query->where('cooperative_id', $cooperativeId))
            ->when($startDate, fn (Builder $query) => $query->whereDateFrom('created_at', $startDate))
            ->when($endDate, fn (Builder $query) => $query->whereDateUntil('created_at', $endDate))
            ->where('status', 'saving');

        $runningProgramAccounts = (clone $runningProgramAccountsQuery)->count();
        $runningProgramMembers = (clone $runningProgramAccountsQuery)
            ->distinct('member_id')
            ->count('member_id');

        // ---- Kartu Laporan Keuangan (SHU, Aset, Ekuitas) ----
        $financeStats = [
            'shu' => null,
            'total_assets' => null,
        ];

        if ($cooperativeId && $startDate && $endDate) {
            $financeService = new FinancialReportService;

            // Income Statement (SHU / Laba Rugi)
            try {
                $income = $financeService->getIncomeStatement($cooperativeId, $startDate, $endDate);
                $financeStats['shu'] = $income['shu'] ?? null;
            } catch (\Throwable $e) {
                // Biarkan kosong jika ada error data
            }

            // Balance Sheet (Posisi Keuangan)
            try {
                $balanceSheet = $financeService->getBalanceSheet($cooperativeId, $endDate);
                $financeStats['total_assets'] = $balanceSheet['assets']['total_assets'] ?? null;
            } catch (\Throwable $e) {
                // Biarkan kosong jika ada error data
            }
        }

        // Helper format rupiah
        $formatCurrency = fn (?float $value): string => $value === null
            ? 'Rp 0'
            : 'Rp '.number_format($value, 0, ',', '.');

        return [
            Stat::make('Total Anggota', $totalMembers)
                ->description($newMembersInPeriod.' anggota baru dalam periode')
                ->descriptionIcon('heroicon-m-user-plus')
                ->color('success'),

            Stat::make('Total Simpanan', $totalSavingsFormatted)
                ->description('Saldo keseluruhan koperasi')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('primary'),

            // Stat::make('Transaksi dalam Periode', $transactionsInPeriod)
            //     ->description($transactionGrowth >= 0 ? '+' . $transactionGrowth . '% dari bulan lalu' : $transactionGrowth . '% dari bulan lalu')
            //     ->descriptionIcon($transactionGrowth >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            //     ->color($transactionGrowth >= 0 ? 'success' : 'danger'),

            // Stat::make('Penarikan dalam Periode', $withdrawalsFormatted)
            //     ->description('Total penarikan dalam periode')
            //     ->descriptionIcon('heroicon-m-arrow-down-tray')
            //     ->color('warning'),

            Stat::make('Rata-rata Saldo Simpanan', $averageBalanceFormatted)
                ->description('Per anggota')
                ->descriptionIcon('heroicon-m-calculator')
                ->color('info'),

            Stat::make('Pinjaman Berjalan', $activeLoans)
                ->description('Jumlah pinjaman aktif')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('warning'),

            Stat::make('Total Pencairan Pinjaman', $totalLoanDisbursedFormatted)
                ->description('Akumulasi pokok pinjaman aktif & selesai')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('primary'),

            Stat::make('Sisa Piutang Pinjaman', $outstandingLoanTotalFormatted)
                ->description('Outstanding dari '.$outstandingBorrowerCount.' anggota peminjam')
                ->descriptionIcon('heroicon-m-scale')
                ->color('danger'),

            // SHU / Laba Bersih periode
            Stat::make('SHU Berjalan', $formatCurrency($financeStats['shu']))
                ->description('Berdasarkan jurnal yang sudah diposting')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color(($financeStats['shu'] ?? 0) >= 0 ? 'success' : 'danger'),

            // Total Aset & Liabilitas+Ekuitas
            Stat::make('Total Aset', $formatCurrency($financeStats['total_assets']))
                ->description('Posisi keuangan akhir periode')
                ->descriptionIcon('heroicon-m-building-library')
                ->color('primary'),

            Stat::make('Program Tabungan (Sedang Berjalan)', $runningProgramAccounts)
                ->description('Dari '.$runningProgramMembers.' anggota')
                ->descriptionIcon('heroicon-m-clock')
                ->color('secondary'),
        ];
    }

    private function getDateRangeFromPeriod($period): array
    {
        $now = now();

        return match ($period) {
            'this_month' => [
                'start' => $now->startOfMonth()->format('Y-m-d'),
                'end' => $now->endOfMonth()->format('Y-m-d'),
            ],
            'last_month' => [
                'start' => $now->subMonth()->startOfMonth()->format('Y-m-d'),
                'end' => $now->subMonth()->endOfMonth()->format('Y-m-d'),
            ],
            'this_year' => [
                'start' => $now->startOfYear()->format('Y-m-d'),
                'end' => $now->endOfYear()->format('Y-m-d'),
            ],
            'last_year' => [
                'start' => $now->subYear()->startOfYear()->format('Y-m-d'),
                'end' => $now->subYear()->endOfYear()->format('Y-m-d'),
            ],
            'last_3_months' => [
                'start' => $now->subMonths(3)->startOfMonth()->format('Y-m-d'),
                'end' => $now->endOfMonth()->format('Y-m-d'),
            ],
            'last_6_months' => [
                'start' => $now->subMonths(6)->startOfMonth()->format('Y-m-d'),
                'end' => $now->endOfMonth()->format('Y-m-d'),
            ],
            'last_12_months' => [
                'start' => $now->subMonths(12)->startOfMonth()->format('Y-m-d'),
                'end' => $now->endOfMonth()->format('Y-m-d'),
            ],
            default => [
                'start' => null,
                'end' => null,
            ]
        };
    }
}
