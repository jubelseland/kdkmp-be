<?php

namespace App\Filament\Widgets;

use App\Models\SavingTransaction;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;

class SavingTransactionWidget extends BaseWidget
{
  protected function getStats(): array
  {
    // Hanya akumulasi transaksi yang sudah dikonfirmasi
    $confirmed = SavingTransaction::query()->where('confirmation_status', 'confirmed');

    // Total transaksi terkonfirmasi
    $totalTransactions = (clone $confirmed)->count();

    // Total setoran terkonfirmasi (pokok, wajib, sukarela)
    $totalDeposits = (clone $confirmed)
      ->whereIn('transaction_type', ['pokok', 'wajib', 'sukarela'])
      ->sum('amount');

    // Total penarikan terkonfirmasi
    $totalWithdrawals = (clone $confirmed)
      ->where('transaction_type', 'penarikan')
      ->sum('amount');

    // Transaksi pending (tetap dihitung terpisah)
    $pendingTransactions = SavingTransaction::where('confirmation_status', 'pending')->count();

    return [
      Stat::make('Total Transaksi', $totalTransactions)
        ->description('Terkonfirmasi')
        ->descriptionIcon('heroicon-m-credit-card')
        ->color('primary'),

      Stat::make('Total Setoran', Number::currency($totalDeposits, 'IDR'))
        ->description('Terkonfirmasi')
        ->descriptionIcon('heroicon-m-arrow-trending-up')
        ->color('success'),

      Stat::make('Total Penarikan', Number::currency($totalWithdrawals, 'IDR'))
        ->description('Terkonfirmasi')
        ->descriptionIcon('heroicon-m-arrow-trending-down')
        ->color('danger'),

      Stat::make('Transaksi Pending', $pendingTransactions)
        ->description('Menunggu konfirmasi')
        ->descriptionIcon('heroicon-m-clock')
        ->color('warning'),
    ];
  }
}
