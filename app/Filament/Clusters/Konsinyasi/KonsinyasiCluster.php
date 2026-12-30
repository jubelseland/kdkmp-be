<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Konsinyasi;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Konsinyasi: Penitip untuk bekerja sehari-hari, Riwayat untuk nota, hitungan, retur, dan bukti bayar, lalu Laporan.
 * Menunya hanya tampil bila fiturnya dinyalakan untuk koperasi dan pengguna berhak atas salah satunya.
 */
class KonsinyasiCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = 'Toko & Penjualan';

    protected static ?string $navigationLabel = 'Konsinyasi';

    protected static ?string $title = 'Konsinyasi';

    protected static ?string $slug = 'konsinyasi';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
