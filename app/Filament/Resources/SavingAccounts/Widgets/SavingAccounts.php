<?php

namespace App\Filament\Resources\SavingAccounts\Widgets;

use App\Models\SavingAccount;
use App\Models\SavingType;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class SavingAccounts extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $totalBalance = (float) SavingAccount::query()->sum('balance');

        $types = SavingType::query()->pluck('id', 'name');
        $byTypeStats = [];

        // Helper format rupiah tanpa desimal, dengan prefix "Rp"
        $formatCurrency = fn (float $value): string => 'Rp '.number_format($value, 0, ',', '.');

        foreach ($types as $typeName => $typeId) {
            $count = SavingAccount::query()->where('saving_type_id', $typeId)->count();
            $balance = (float) SavingAccount::query()->where('saving_type_id', $typeId)->sum('balance');
            $byTypeStats[] = Stat::make($typeName, $formatCurrency($balance))
                ->description(Number::format($count).' rekening')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('primary');
        }

        return array_merge([
            Stat::make('Total Saldo', $formatCurrency($totalBalance))
                ->description('Akumulasi semua rekening')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('success'),
        ], $byTypeStats);
    }
}
