<?php

namespace App\Filament\Superadmin\Widgets;

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Loan;
use App\Models\Member;
use App\Models\Order;
use App\Models\PosTransaction;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\User;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class PlatformStatsOverview extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;
    use InteractsWithPageFilters;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Ringkasan statistik platform';

    public function getHeading(): ?string
    {
        return 'Ringkasan statistik platform';
    }

    /** Override in subclasses to scope stats to a specific cooperative type */
    protected ?CooperativeType $cooperativeType = CooperativeType::KDKMP;

    protected function getStats(): array
    {
        $startDate = $this->pageFilters['startDate'] ?? null;
        $endDate = $this->pageFilters['endDate'] ?? null;
        $period = $this->pageFilters['period'] ?? null;

        if ($period) {
            $dateRange = $this->getDateRangeFromPeriod($period);
            $startDate = $dateRange['start'];
            $endDate = $dateRange['end'];
        }

        $cooperativesQuery = Cooperative::query();
        if ($this->cooperativeType) {
            $cooperativesQuery->where('type', $this->cooperativeType->value);
        }

        $cooperativesCount = (clone $cooperativesQuery)->count();
        $activeCooperatives = (clone $cooperativesQuery)->where('status', 'active')->count();

        $cooperativeIds = $this->cooperativeType
            ? Cooperative::where('type', $this->cooperativeType->value)->pluck('id')
            : null;

        $activeMembersQuery = Member::query()->where('membership_status', 'active');
        $pendingCoopAdminsQuery = $this->cooperativeAdminUsersQuery($cooperativeIds)
            ->where('status', User::STATUS_PENDING);
        $approvedCoopUsersQuery = $this->cooperativeAdminUsersQuery($cooperativeIds)
            ->where('status', User::STATUS_APPROVED);
        $savingsTransactionsQuery = SavingTransaction::query()->where('confirmation_status', 'confirmed');
        $completedOrdersQuery = Order::query()->where('status', 'completed');
        $completedPosTransactionsQuery = PosTransaction::query()->where('status', 'completed');
        $loanPortfolioQuery = Loan::query()->whereIn('status', ['active', 'overdue', 'defaulted']);
        $problematicLoansQuery = Loan::query()->whereIn('status', ['overdue', 'defaulted']);

        if ($cooperativeIds) {
            $activeMembersQuery->whereIn('cooperative_id', $cooperativeIds);
            $savingsTransactionsQuery->whereHas('savingAccount', fn ($q) => $q->whereIn('cooperative_id', $cooperativeIds));
            $completedOrdersQuery->whereIn('cooperative_id', $cooperativeIds);
            $completedPosTransactionsQuery->whereIn('cooperative_id', $cooperativeIds);
            $loanPortfolioQuery->whereIn('cooperative_id', $cooperativeIds);
            $problematicLoansQuery->whereIn('cooperative_id', $cooperativeIds);
        }

        foreach (
            [
                $activeMembersQuery,
                $pendingCoopAdminsQuery,
                $approvedCoopUsersQuery,
                $savingsTransactionsQuery,
                $completedOrdersQuery,
                $loanPortfolioQuery,
                $problematicLoansQuery,
            ] as $query
        ) {
            if ($startDate) {
                $query->whereDateFrom('created_at', $startDate);
            }

            if ($endDate) {
                $query->whereDateUntil('created_at', $endDate);
            }
        }

        if ($startDate) {
            $completedPosTransactionsQuery->whereDateFrom('transaction_date', $startDate);
        }

        if ($endDate) {
            $completedPosTransactionsQuery->whereDateUntil('transaction_date', $endDate);
        }

        $activeMembers = $activeMembersQuery->count();
        $pendingCoopAdmins = $pendingCoopAdminsQuery->count();
        $approvedCoopUsers = $approvedCoopUsersQuery->count();
        $simpananPokokTotal = $this->getSavingBalanceByTypeKeyword('pokok');
        $simpananWajibTotal = $this->getSavingBalanceByTypeKeyword('wajib');
        $simpananSukarelaTotal = $this->getSavingBalanceByTypeKeyword('sukarela');
        $totalSimpananUtama = $simpananPokokTotal + $simpananWajibTotal + $simpananSukarelaTotal;
        $completedOrders = $completedOrdersQuery->count();
        $marketplaceRevenue = (float) ($completedOrdersQuery->sum('total_amount') ?? 0);
        $completedPosTransactions = $completedPosTransactionsQuery->count();
        $posRevenue = (float) ($completedPosTransactionsQuery->sum('total_amount') ?? 0);
        $marketplaceAov = $completedOrders > 0 ? ($marketplaceRevenue / $completedOrders) : 0.0;
        $posAov = $completedPosTransactions > 0 ? ($posRevenue / $completedPosTransactions) : 0.0;
        $loanPortfolioCount = $loanPortfolioQuery->count();
        $loanExposure = (float) ($loanPortfolioQuery->sum('total_loan_amount') ?? 0);
        $problematicLoanCount = $problematicLoansQuery->count();
        $nplPercentage = $loanPortfolioCount > 0
            ? ($problematicLoanCount / $loanPortfolioCount) * 100
            : 0.0;

        return [
            Stat::make('Total Koperasi Terdaftar', number_format($cooperativesCount, 0, ',', '.'))
                ->description($activeCooperatives.' koperasi aktif')
                ->descriptionIcon('heroicon-m-building-office-2')
                ->color('primary'),

            Stat::make('Total Anggota Aktif', number_format($activeMembers, 0, ',', '.'))
                ->description('Akumulasi lintas koperasi')
                ->descriptionIcon('heroicon-m-users')
                ->color('success'),

            Stat::make('Admin Koperasi Aktif', number_format($approvedCoopUsers, 0, ',', '.'))
                ->description('Admin koperasi terverifikasi')
                ->descriptionIcon('heroicon-m-user-group')
                ->color('info'),

            Stat::make('Menunggu Verifikasi', number_format($pendingCoopAdmins, 0, ',', '.'))
                ->description('Pendaftaran admin koperasi belum diverifikasi')
                ->descriptionIcon('heroicon-m-clock')
                ->color($pendingCoopAdmins > 0 ? 'warning' : 'success'),

            Stat::make('Total Simpanan (Pokok+Wajib+Sukarela)', $this->formatCurrency($totalSimpananUtama))
                ->description('Akumulasi saldo 3 jenis simpanan utama')
                ->descriptionIcon('heroicon-m-wallet')
                ->color('success'),

            Stat::make('Simpanan Pokok', $this->formatCurrency($simpananPokokTotal))
                ->description('Total saldo simpanan pokok')
                ->descriptionIcon('heroicon-m-building-library')
                ->color('info'),

            Stat::make('Simpanan Wajib', $this->formatCurrency($simpananWajibTotal))
                ->description('Total saldo simpanan wajib')
                ->descriptionIcon('heroicon-m-shield-check')
                ->color('warning'),

            Stat::make('Simpanan Sukarela', $this->formatCurrency($simpananSukarelaTotal))
                ->description('Total saldo simpanan sukarela')
                ->descriptionIcon('heroicon-m-heart')
                ->color('primary'),

            Stat::make('Omset Sembako Marketplace', $this->formatCurrency($marketplaceRevenue))
                ->description($completedOrders.' order selesai')
                ->descriptionIcon('heroicon-m-globe-alt')
                ->color('primary'),

            Stat::make('Omset Sembako POS', $this->formatCurrency($posRevenue))
                ->description($completedPosTransactions.' transaksi selesai | Rata-rata nilai per transaksi '.$this->formatCurrency($posAov))
                ->descriptionIcon('heroicon-m-calculator')
                ->color('info'),

            Stat::make('Piutang Pinjaman', $this->formatCurrency($loanExposure))
                ->description($loanPortfolioCount.' pinjaman aktif/overdue/defaulted')
                ->descriptionIcon('heroicon-m-scale')
                ->color('warning'),

            Stat::make('Tingkat Pinjaman Bermasalah', $this->formatPercentage($nplPercentage))
                ->description($problematicLoanCount.' pinjaman bermasalah (overdue/defaulted)')
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color($this->getNplColor($nplPercentage)),
        ];
    }

    private function formatCurrency(float $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }

    private function formatPercentage(float $value): string
    {
        return number_format($value, 2, ',', '.').'%';
    }

    private function getNplColor(float $nplPercentage): string
    {
        return match (true) {
            $nplPercentage >= 8 => 'danger',
            $nplPercentage >= 5 => 'warning',
            default => 'success',
        };
    }

    private function cooperativeAdminUsersQuery(?iterable $cooperativeIds = null): Builder
    {
        $query = User::query()
            ->whereNotNull('cooperative_id')
            ->whereHas('roles');

        if ($cooperativeIds) {
            $query->whereIn('cooperative_id', $cooperativeIds);
        }

        return $query;
    }

    private function getSavingBalanceByTypeKeyword(string $keyword): float
    {
        $query = SavingAccount::query()
            ->whereHas('savingType', fn ($q) => $q->where('name', 'like', '%'.$keyword.'%'));

        if ($this->cooperativeType) {
            $cooperativeIds = Cooperative::where('type', $this->cooperativeType->value)->pluck('id');
            $query->whereIn('cooperative_id', $cooperativeIds);
        }

        return (float) ($query->sum('balance') ?? 0);
    }

    private function getDateRangeFromPeriod(string $period): array
    {
        $now = now();

        return match ($period) {
            'this_month' => [
                'start' => $now->copy()->startOfMonth()->format('Y-m-d'),
                'end' => $now->copy()->endOfMonth()->format('Y-m-d'),
            ],
            'last_month' => [
                'start' => $now->copy()->subMonth()->startOfMonth()->format('Y-m-d'),
                'end' => $now->copy()->subMonth()->endOfMonth()->format('Y-m-d'),
            ],
            'this_year' => [
                'start' => $now->copy()->startOfYear()->format('Y-m-d'),
                'end' => $now->copy()->endOfYear()->format('Y-m-d'),
            ],
            'last_year' => [
                'start' => $now->copy()->subYear()->startOfYear()->format('Y-m-d'),
                'end' => $now->copy()->subYear()->endOfYear()->format('Y-m-d'),
            ],
            'last_3_months' => [
                'start' => $now->copy()->subMonths(3)->startOfMonth()->format('Y-m-d'),
                'end' => $now->copy()->endOfMonth()->format('Y-m-d'),
            ],
            'last_6_months' => [
                'start' => $now->copy()->subMonths(6)->startOfMonth()->format('Y-m-d'),
                'end' => $now->copy()->endOfMonth()->format('Y-m-d'),
            ],
            'last_12_months' => [
                'start' => $now->copy()->subMonths(12)->startOfMonth()->format('Y-m-d'),
                'end' => $now->copy()->endOfMonth()->format('Y-m-d'),
            ],
            default => [
                'start' => null,
                'end' => null,
            ],
        };
    }
}
