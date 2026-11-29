<?php

namespace App\Filament\Navigation;

use App\Filament\Resources;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Resources\Pages\ListRecords;

/**
 * Menu Pengaturan panel pengelola koperasi: satu menu di sidebar, isinya berupa tab di atas
 * halaman. Ubah tab, urutan, dan nama di sini.
 */
final class CooperativeSettings
{
    public const MENU_LABEL = 'Pengaturan';

    /**
     * Tab berurutan: kelas resource => nama tab. Hanya setelan; menu kerja dan laporan
     * tetap di sidebar (lihat CooperativeMenu).
     *
     * @return array<class-string, string>
     */
    public static function tabs(): array
    {
        return [
            Resources\SavingTypes\SavingTypeResource::class => 'Jenis Simpanan',
            Resources\LoanTypes\LoanTypeResource::class => 'Jenis Pinjaman',
            Resources\ChartOfAccounts\ChartOfAccountResource::class => 'Kode Akun',
            Resources\PaymentMethods\PaymentMethodResource::class => 'Pembayaran',
            Resources\ShuAllocationTypes\ShuAllocationTypeResource::class => 'Alokasi SHU',
            Resources\ShuAllocationSettings\ShuAllocationSettingResource::class => 'Aturan SHU',
            Resources\DeliverySettings\DeliverySettingResource::class => 'Ongkos Kirim',
        ];
    }

    /**
     * @return array<int, class-string>
     */
    public static function classes(): array
    {
        return array_keys(self::tabs());
    }

    /**
     * Bar tab untuk halaman yang sedang dibuka; kosong bila bukan halaman pengaturan.
     *
     * @param  array<int, string>  $scopes  kelas halaman dan resource dari render hook
     */
    public static function renderTabs(array $scopes): string
    {
        $panel = Filament::getCurrentPanel();

        if (! $panel || ! in_array($panel->getId(), CooperativeMenu::PANELS, true)) {
            return '';
        }

        $current = array_values(array_intersect($scopes, self::classes()))[0] ?? null;

        if ($current === null) {
            return '';
        }

        $tabs = self::availableTabs($panel);

        if (! isset($tabs[$current])) {
            return '';
        }

        // Di halaman daftar, tab dan tabel disatukan; halaman buat/ubah tetap dengan judulnya.
        $isList = array_filter($scopes, fn (string $scope): bool => is_subclass_of($scope, ListRecords::class)) !== [];

        return view('filament.settings.tabs', ['tabs' => $tabs, 'current' => $current, 'isList' => $isList])->render();
    }

    /**
     * Tab yang terdaftar di panel dan boleh diakses pengguna.
     *
     * @return array<class-string, string>
     */
    public static function availableTabs(Panel $panel): array
    {
        $registered = array_flip($panel->getResources());

        return array_filter(
            self::tabs(),
            fn (string $class): bool => isset($registered[$class]) && $class::canAccess(),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
