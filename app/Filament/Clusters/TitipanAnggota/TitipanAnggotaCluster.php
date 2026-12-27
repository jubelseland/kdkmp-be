<?php

declare(strict_types=1);

namespace App\Filament\Clusters\TitipanAnggota;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Titipan Anggota (konsinyasi): barang titipan, titip masuk, hitung sisa, retur, bayar penitip, dan laporan.
 * Menunya hanya tampil bila fiturnya dinyalakan untuk koperasi dan pengguna berhak atas salah satu layarnya.
 */
class TitipanAnggotaCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = 'Toko & Penjualan';

    protected static ?string $navigationLabel = 'Titipan Anggota';

    protected static ?string $title = 'Titipan Anggota';

    protected static ?string $slug = 'titipan-anggota';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
