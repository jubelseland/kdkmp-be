<?php

namespace App\Filament\Navigation;

use AchyutN\FilamentLogViewer\LogTable;
use App\Filament\Pages;
use App\Filament\Resources;
use Filament\Navigation\NavigationGroup;

/**
 * Susunan menu panel pengelola koperasi (admin dan koperasi), dikelompokkan menurut pekerjaan.
 *
 * Diatur di satu tempat karena banyak resource juga dipakai panel dinas, yang memakai nama
 * dan grup bawaan masing-masing resource. Resource baru yang belum didaftarkan di sini tetap
 * muncul dengan grup bawaannya.
 */
final class CooperativeMenu
{
    /**
     * @var array<int, string>
     */
    public const PANELS = ['admin', 'koperasi'];

    /**
     * Grup berurutan sesuai tampilan. Ikon ada di grup, bukan di menu di dalamnya.
     *
     * @return array<int, NavigationGroup>
     */
    public static function groups(): array
    {
        return collect([
            'Anggota' => 'heroicon-o-users',
            'Simpanan' => 'heroicon-o-banknotes',
            'Pinjaman' => 'heroicon-o-credit-card',
            'Toko & Penjualan' => 'heroicon-o-building-storefront',
            'Kurir' => 'heroicon-o-truck',
            'Program Tabungan' => 'heroicon-o-gift',
            'Pembukuan' => 'heroicon-o-book-open',
            'Laporan Keuangan' => 'heroicon-o-chart-bar',
            'Koperasi' => 'heroicon-o-building-office-2',
            'Pengaturan' => 'heroicon-o-cog-6-tooth',
        ])
            ->map(fn (string $icon, string $label): NavigationGroup => NavigationGroup::make()->label($label)->icon($icon))
            ->values()
            ->all();
    }

    /**
     * Menu tanpa grup di bagian paling atas.
     *
     * @return array<class-string, array{label: string, sort: int}>
     */
    public static function pinned(): array
    {
        return [
            Pages\Dashboard::class => ['label' => 'Dasbor', 'sort' => -40],
            Pages\Pos::class => ['label' => 'Kasir', 'sort' => -30],
            Resources\PaymentGatewayCallbackEvents\PaymentGatewayCallbackEventResource::class => ['label' => 'Pembayaran Perlu Ditinjau', 'sort' => -20],
            Pages\HomePage::class => ['label' => 'Halaman Beranda', 'sort' => -10],
        ];
    }

    /**
     * Isi tiap grup, berurutan: kelas resource atau halaman => nama menu.
     *
     * @return array<string, array<class-string, string>>
     */
    public static function items(): array
    {
        return [
            'Anggota' => [
                Resources\Members\MemberResource::class => 'Data Anggota',
                Resources\MemberResignations\MemberResignationResource::class => 'Pengunduran Diri',
            ],
            'Simpanan' => [
                Resources\SavingAccounts\SavingAccountResource::class => 'Rekening Simpanan',
                Resources\SavingObligations\SavingObligationResource::class => 'Simpanan Wajib & Pokok',
                Resources\SavingWithdrawals\SavingWithdrawalResource::class => 'Penarikan Simpanan',
                Resources\SavingTransactions\SavingTransactionResource::class => 'Transaksi Simpanan',
                Pages\SavingReport::class => 'Rekap Simpanan',
            ],
            'Pinjaman' => [
                Resources\Loans\LoanResource::class => 'Pengajuan Pinjaman',
                Resources\LoanSchedules\LoanScheduleResource::class => 'Jadwal Angsuran',
                Resources\LoanPayments\LoanPaymentResource::class => 'Pembayaran Angsuran',
            ],
            'Toko & Penjualan' => [
                Resources\PosTransactions\PosTransactionResource::class => 'Penjualan Kasir',
                Resources\Orders\OrderResource::class => 'Pesanan Online',
                Resources\Products\ProductResource::class => 'Produk',
                Resources\ProductCategories\ProductCategoryResource::class => 'Kategori Produk',
                Resources\Inventories\InventoryResource::class => 'Stok',
                Resources\Stores\StoreResource::class => 'Data Toko',
            ],
            'Kurir' => [
                Resources\Couriers\CourierResource::class => 'Mitra Kurir',
                Resources\CourierWallets\CourierWalletResource::class => 'Dompet Kurir',
                Resources\CourierWithdrawals\CourierWithdrawalResource::class => 'Penarikan Saldo Kurir',
                Resources\CourierEducationContents\CourierEducationContentResource::class => 'Edukasi Kurir',
            ],
            'Program Tabungan' => [
                Resources\ProgramTypes\ProgramTypeResource::class => 'Jenis Tabungan',
                Resources\Partners\PartnerResource::class => 'Mitra Tabungan',
                Resources\ProgramPackages\ProgramPackageResource::class => 'Paket Tabungan',
                Resources\ProgramAccounts\ProgramAccountResource::class => 'Rekening Tabungan',
                Resources\ProgramObligations\ProgramObligationResource::class => 'Jadwal Cicilan',
                Resources\ProgramTransactions\ProgramTransactionResource::class => 'Transaksi Tabungan',
            ],
            'Pembukuan' => [
                Resources\JournalEntries\JournalEntryResource::class => 'Jurnal',
                Resources\FixedAssets\FixedAssetResource::class => 'Pembelian Aset Tetap',
                Resources\ShuPeriods\ShuPeriodResource::class => 'Periode SHU',
                Resources\ShuDistributions\ShuDistributionResource::class => 'Pembagian SHU',
            ],
            'Laporan Keuangan' => [
                Resources\GeneralLedgerReports\GeneralLedgerReportResource::class => 'Buku Besar',
                Resources\TrialBalanceReports\TrialBalanceReportResource::class => 'Neraca Saldo',
                Pages\IncomeStatementReport::class => 'Laporan PHU',
                Pages\EquityStatementReport::class => 'Laporan Perubahan Ekuitas',
                Pages\BalanceSheetReport::class => 'Laporan Posisi Keuangan',
                Resources\CashFlowReports\CashFlowReportResource::class => 'Laporan Arus Kas',
            ],
            'Koperasi' => [
                Resources\Cooperatives\CooperativeResource::class => 'Data Koperasi',
                Resources\MonitoringResults\MonitoringResultResource::class => 'Hasil Monitoring',
                Resources\Articles\ArticleResource::class => 'Artikel & Berita',
                Resources\Users\UserResource::class => 'Pengguna',
            ],
            'Pengaturan' => [
                Resources\SavingTypes\SavingTypeResource::class => 'Jenis Simpanan',
                Resources\LoanTypes\LoanTypeResource::class => 'Jenis Pinjaman',
                Resources\ChartOfAccounts\ChartOfAccountResource::class => 'Kode Akun',
                Resources\PaymentMethods\PaymentMethodResource::class => 'Metode Pembayaran',
                Resources\DeliverySettings\DeliverySettingResource::class => 'Ongkos Kirim',
                Resources\ShuAllocationTypes\ShuAllocationTypeResource::class => 'Alokasi SHU',
                Resources\ShuAllocationSettings\ShuAllocationSettingResource::class => 'Pengaturan Alokasi SHU',
                Resources\ReportingPeriods\ReportingPeriodResource::class => 'Periode Pelaporan',
                Resources\CooperativeDocumentTypes\CooperativeDocumentTypeResource::class => 'Jenis Dokumen',
                Resources\Provinces\ProvinceResource::class => 'Provinsi',
                Resources\Regencies\RegencyResource::class => 'Kota/Kabupaten',
                Resources\Districts\DistrictResource::class => 'Kecamatan',
                Resources\Villages\VillageResource::class => 'Desa/Kelurahan',
                config('filament-logger.activity_resource') => 'Catatan Aktivitas',
                LogTable::class => 'Log Aplikasi',
            ],
        ];
    }
}
