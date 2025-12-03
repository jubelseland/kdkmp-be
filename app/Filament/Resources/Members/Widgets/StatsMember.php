<?php

namespace App\Filament\Resources\Members\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use App\Models\Member;

class StatsMember extends StatsOverviewWidget
{
  protected static bool $isLazy = false;

  protected function getStats(): array
  {
    $totalMembers = Member::query()->count();
    $totalMale = Member::query()->where('gender', 'male')->count();
    $totalFemale = Member::query()->where('gender', 'female')->count();

    return [
      Stat::make('Total Anggota', (string) $totalMembers)
        ->icon('heroicon-m-user-group'),
      Stat::make('Laki-laki', (string) $totalMale)
        ->icon('heroicon-m-user'),
      Stat::make('Perempuan', (string) $totalFemale)
        ->icon('heroicon-m-user'),
    ];
  }
}
