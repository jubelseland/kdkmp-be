<?php

namespace App\Filament\Widgets;

use App\Models\SavingAccount;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;

class SavingSummaryWidget extends BaseWidget
{
  protected function getStats(): array
  {
    $totalPokok = SavingAccount::whereHas('savingType', function ($query) {
      $query->where('name', 'Simpanan Pokok');
    })->sum('balance');

    $totalWajib = SavingAccount::whereHas('savingType', function ($query) {
      $query->where('name', 'Simpanan Wajib');
    })->sum('balance');

    $totalSukarela = SavingAccount::whereHas('savingType', function ($query) {
      $query->where('name', 'Simpanan Sukarela');
    })->sum('balance');

    $totalKeseluruhan = $totalPokok + $totalWajib + $totalSukarela;

    return [
      Stat::make('Total Simpanan Pokok', Number::currency($totalPokok, 'IDR'))
        ->description('Semua waktu')
        ->descriptionIcon('heroicon-m-banknotes')
        ->color('primary'),

      Stat::make('Total Simpanan Wajib', Number::currency($totalWajib, 'IDR'))
        ->description('Semua waktu')
        ->descriptionIcon('heroicon-m-banknotes')
        ->color('success'),

      Stat::make('Total Simpanan Sukarela', Number::currency($totalSukarela, 'IDR'))
        ->description('Semua waktu')
        ->descriptionIcon('heroicon-m-banknotes')
        ->color('warning'),

      Stat::make('Total Keseluruhan', Number::currency($totalKeseluruhan, 'IDR'))
        ->description('Semua waktu')
        ->descriptionIcon('heroicon-m-banknotes')
        ->color('info'),
    ];
  }
}
