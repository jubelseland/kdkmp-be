<?php

namespace App\Filament\Resources\SavingTransactions\Widgets;

use App\Filament\Resources\SavingTransactions\Pages\ListSavingTransactions;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class SavingTransactionWidget extends BaseWidget
{
    use HasSkeletonPlaceholder;
    use InteractsWithPageTable;

    protected ?string $pollingInterval = null;

    protected function getTablePage(): string
    {
        return ListSavingTransactions::class;
    }

    protected function getStats(): array
    {
        // Satu query agregat untuk keempat angka (sebelumnya empat query terpisah).
        // Ikut filter dan pencarian tabel, tetapi tidak ikut tab status: tiap kartu sudah
        // menyaring statusnya sendiri, sehingga di tab lain angkanya akan nol.
        // Tabnya diganti di salinan halaman, karena properti milik widget bersifat reaktif.
        $page = $this->getTablePageInstance();
        $page->activeTab = 'all';

        $totals = $page->getFilteredSortedTableQuery()
            ->reorder()
            ->toBase()
            ->selectRaw("
                SUM(CASE WHEN confirmation_status = 'confirmed' THEN 1 ELSE 0 END) as confirmed_count,
                SUM(CASE WHEN confirmation_status = 'confirmed' AND transaction_type IN ('pokok', 'wajib', 'sukarela') THEN amount ELSE 0 END) as deposits,
                SUM(CASE WHEN confirmation_status = 'confirmed' AND transaction_type = 'penarikan' THEN amount ELSE 0 END) as withdrawals,
                SUM(CASE WHEN confirmation_status = 'pending' THEN 1 ELSE 0 END) as pending_count
            ")
            ->first();

        // Hanya akumulasi transaksi yang sudah dikonfirmasi
        $totalTransactions = (int) ($totals->confirmed_count ?? 0);
        $totalDeposits = (float) ($totals->deposits ?? 0);
        $totalWithdrawals = (float) ($totals->withdrawals ?? 0);
        $pendingTransactions = (int) ($totals->pending_count ?? 0);

        // Format rupiah: Rp 1.000.000 (tanpa desimal)
        $formatCurrency = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');

        // Tandai bila angkanya bukan keseluruhan, supaya filter yang lupa dilepas tidak salah baca.
        $isFiltered = filled($page->tableSearch) || count($page->getTable()->getFilterIndicators()) > 0;
        $suffix = $isFiltered ? ' · sesuai filter' : '';

        return [
            Stat::make('Total Transaksi', $totalTransactions)
                ->description('Terkonfirmasi'.$suffix)
                ->descriptionIcon('heroicon-m-credit-card')
                ->color('success'),

            Stat::make('Total Setoran', $formatCurrency($totalDeposits))
                ->description('Terkonfirmasi'.$suffix)
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),

            Stat::make('Total Penarikan', $formatCurrency($totalWithdrawals))
                ->description('Terkonfirmasi'.$suffix)
                ->descriptionIcon('heroicon-m-arrow-trending-down')
                ->color('danger'),

            Stat::make('Menunggu Persetujuan', $pendingTransactions)
                ->description('Menunggu konfirmasi'.$suffix)
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning'),
        ];
    }
}
