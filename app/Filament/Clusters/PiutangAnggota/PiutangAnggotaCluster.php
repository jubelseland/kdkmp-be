<?php

namespace App\Filament\Clusters\PiutangAnggota;

use App\Filament\Pages\MemberCredit\ManageCreditLimits;
use App\Filament\Pages\MemberCredit\ReceivableAgingReport;
use App\Filament\Resources\MemberReceivablePayments\MemberReceivablePaymentResource;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Piutang belanja kredit anggota. Semua layarnya (Tagihan, Pelunasan, Limit Anggota, Umur Piutang) berpindah
 * lewat subnavigasi cluster ini, jadi halaman tidak perlu tombol navigasi sendiri di kepalanya.
 *
 * Isinya: {@see MemberReceivableResource},
 * {@see MemberReceivablePaymentResource},
 * {@see ManageCreditLimits}, dan {@see ReceivableAgingReport}.
 */
class PiutangAnggotaCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Toko & Penjualan';

    protected static ?string $navigationLabel = 'Piutang Anggota';

    protected static ?string $title = 'Piutang Anggota';

    protected static ?string $slug = 'piutang-anggota';

    /** Tab horizontal di atas isi halaman: halaman aktif langsung terlihat dan tabel tetap lebar penuh. */
    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
