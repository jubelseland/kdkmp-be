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
        // Satu query GROUP BY untuk jumlah dan saldo semua jenis (sebelumnya tiga query per jenis).
        $totals = SavingAccount::query()
            ->selectRaw('saving_type_id, COUNT(*) as total, SUM(balance) as total_balance')
            ->groupBy('saving_type_id')
            ->get()
            ->keyBy('saving_type_id');

        $totalBalance = (float) $totals->sum('total_balance');

        $types = SavingType::query()->pluck('id', 'name');
        $byTypeStats = [];

        // Helper format rupiah tanpa desimal, dengan prefix "Rp"
        $formatCurrency = fn (float $value): string => 'Rp '.number_format($value, 0, ',', '.');

        foreach ($types as $typeName => $typeId) {
            $count = (int) ($totals[$typeId]->total ?? 0);
            $balance = (float) ($totals[$typeId]->total_balance ?? 0);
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
