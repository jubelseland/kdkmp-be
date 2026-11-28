<?php

namespace App\Filament\Resources\LoanPayments\Widgets;

use App\Models\LoanPayment;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class LoanPaymentWidget extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $totalPayments = LoanPayment::count();
        $pendingPayments = LoanPayment::pending()->count();
        $confirmedPayments = LoanPayment::confirmed()->count();
        $rejectedPayments = LoanPayment::rejected()->count();

        $totalAmount = LoanPayment::confirmed()->sum('amount');
        $totalPrincipal = LoanPayment::confirmed()->sum('principal_payment');
        $totalInterest = LoanPayment::confirmed()->sum('interest_payment');
        $totalLateFee = LoanPayment::confirmed()->sum('late_fee_payment');

        $todayPayments = LoanPayment::confirmed()
            ->whereDate('payment_date', today())
            ->sum('amount');

        return [
            Stat::make('Total Pembayaran', $totalPayments)
                ->description('Semua pembayaran pinjaman')
                ->descriptionIcon('heroicon-m-credit-card')
                ->color('primary')
                ->chart($this->getPaymentChart()),

            Stat::make('Menunggu Konfirmasi', $pendingPayments)
                ->description('Pembayaran yang belum dikonfirmasi')
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning'),

            Stat::make('Dikonfirmasi', $confirmedPayments)
                ->description('Pembayaran yang sudah dikonfirmasi')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),

            Stat::make('Ditolak', $rejectedPayments)
                ->description('Pembayaran yang ditolak')
                ->descriptionIcon('heroicon-m-x-circle')
                ->color('danger'),

            Stat::make('Total Dikonfirmasi', 'Rp '.number_format($totalAmount, 0, ',', '.'))
                ->description('Total pembayaran yang dikonfirmasi')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('success'),

            Stat::make('Hari Ini', 'Rp '.number_format($todayPayments, 0, ',', '.'))
                ->description('Pembayaran hari ini')
                ->descriptionIcon('heroicon-m-calendar-days')
                ->color('info'),
        ];
    }

    protected function getPaymentChart(): array
    {
        // Get last 7 days of payment data
        $chartData = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = now()->subDays($i);
            $count = LoanPayment::whereDate('created_at', $date->toDateString())->count();
            $chartData[] = $count;
        }

        return $chartData;
    }
}
