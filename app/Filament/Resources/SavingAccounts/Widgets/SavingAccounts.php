<?php

namespace App\Filament\Resources\SavingAccounts\Widgets;

use App\Models\SavingAccount;
use App\Models\SavingType;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;

class SavingAccounts extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $totalBalance = (float) SavingAccount::query()->sum('balance');

        $types = SavingType::query()->pluck('id', 'name');
        $byTypeStats = [];
        foreach ($types as $typeName => $typeId) {
            $count = SavingAccount::query()->where('saving_type_id', $typeId)->count();
            $balance = (float) SavingAccount::query()->where('saving_type_id', $typeId)->sum('balance');
            $byTypeStats[] = Stat::make($typeName, Number::currency($balance, 'IDR'))
                ->description(Number::format($count) . ' rekening')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('primary');
        }

        return array_merge([
            Stat::make('Total Saldo', Number::currency($totalBalance, 'IDR'))
                ->description('Akumulasi semua rekening')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('success'),
        ], $byTypeStats);
    }
}
