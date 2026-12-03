<?php

namespace App\Filament\Navigation;

use App\Filament\Clusters\Pengaturan\PengaturanCluster;
use App\Filament\Resources;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;

/**
 * Menu Pengaturan panel pengelola koperasi: satu menu di sidebar yang membuka
 * {@see PengaturanCluster}. Ubah kelompok, urutan, dan nama
 * menu sampingnya di sini.
 */
final class CooperativeSettings
{
    public const MENU_LABEL = 'Pengaturan';

    /**
     * Kelompok berurutan: judul kelompok => [kelas resource => nama menu]. Hanya setelan; menu
     * kerja dan laporan tetap di sidebar (lihat CooperativeMenu). Resource yang ditambahkan di
     * sini juga perlu memakai trait InSettingsCluster.
     *
     * @return array<string, array<class-string, string>>
     */
    public static function groups(): array
    {
        return [
            'Simpan Pinjam' => [
                Resources\SavingTypes\SavingTypeResource::class => 'Jenis Simpanan',
                Resources\LoanTypes\LoanTypeResource::class => 'Jenis Pinjaman',
            ],
            'Keuangan' => [
                Resources\PaymentMethods\PaymentMethodResource::class => 'Metode Pembayaran',
                Resources\ChartOfAccounts\ChartOfAccountResource::class => 'Kode Akun',
                Resources\ShuAllocationTypes\ShuAllocationTypeResource::class => 'Alokasi SHU',
                Resources\ShuAllocationSettings\ShuAllocationSettingResource::class => 'Aturan SHU',
            ],
            'Toko' => [
                Resources\DeliverySettings\DeliverySettingResource::class => 'Ongkos Kirim',
                Resources\PrinterSettings\PrinterSettingResource::class => 'Printer',
            ],
        ];
    }

    /**
     * Ikon tiap menu di menu samping Pengaturan, menggantikan titik bawaan Filament.
     *
     * @return array<class-string, Heroicon>
     */
    public static function icons(): array
    {
        return [
            Resources\SavingTypes\SavingTypeResource::class => Heroicon::OutlinedBanknotes,
            Resources\LoanTypes\LoanTypeResource::class => Heroicon::OutlinedCreditCard,
            Resources\PaymentMethods\PaymentMethodResource::class => Heroicon::OutlinedWallet,
            Resources\ChartOfAccounts\ChartOfAccountResource::class => Heroicon::OutlinedQueueList,
            Resources\ShuAllocationTypes\ShuAllocationTypeResource::class => Heroicon::OutlinedChartPie,
            Resources\ShuAllocationSettings\ShuAllocationSettingResource::class => Heroicon::OutlinedAdjustmentsHorizontal,
            Resources\DeliverySettings\DeliverySettingResource::class => Heroicon::OutlinedTruck,
            Resources\PrinterSettings\PrinterSettingResource::class => Heroicon::OutlinedPrinter,
        ];
    }

    /**
     * Semua menu pengaturan tanpa kelompok, dalam urutan tampil.
     *
     * @return array<class-string, string>
     */
    public static function items(): array
    {
        return array_merge(...array_values(self::groups()));
    }

    /**
     * @return array<int, class-string>
     */
    public static function classes(): array
    {
        return array_keys(self::items());
    }

    /**
     * Nama, kelompok, dan urutan sebuah resource di menu samping.
     *
     * @return array{label: string, group: string, sort: int}|null
     */
    public static function find(string $class): ?array
    {
        $sort = 0;

        foreach (self::groups() as $group => $items) {
            foreach ($items as $resource => $label) {
                $sort++;

                if ($resource === $class) {
                    return ['label' => $label, 'group' => $group, 'sort' => $sort];
                }
            }
        }

        return null;
    }

    /**
     * Menu pengaturan yang terdaftar di panel dan boleh diakses pengguna.
     *
     * @return array<class-string, string>
     */
    public static function availableItems(Panel $panel): array
    {
        $registered = array_flip($panel->getResources());

        return array_filter(
            self::items(),
            fn (string $class): bool => isset($registered[$class]) && $class::canAccess(),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
