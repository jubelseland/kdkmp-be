<?php

namespace App\Support\Shield;

use App\Enums\RoleAudience;
use App\Policies\PosShiftPolicy;
use App\Policies\PosTransactionPolicy;
use App\Policies\ProductPolicy;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\MemberCreditService;
use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use Filament\Resources\Resource;

final class ShieldPermissionUi
{
    public const PORTAL_COOPERATIVE = 'cooperative';

    public const PORTAL_DINAS = 'dinas';

    public const PORTAL_PIMPINAN = 'pimpinan';

    public const PORTAL_OPS = 'ops';

    public const PORTAL_SHARED = 'shared';

    public const DOMAIN_MEMBERSHIP = 'membership';

    public const DOMAIN_SAVINGS = 'savings';

    public const DOMAIN_PROGRAM = 'program';

    public const DOMAIN_LOANS = 'loans';

    public const DOMAIN_STORE = 'store';

    public const DOMAIN_COURIER = 'courier';

    public const DOMAIN_FINANCE = 'finance';

    public const DOMAIN_SHU = 'shu';

    public const DOMAIN_COOPERATIVE = 'cooperative_mgmt';

    public const DOMAIN_REGION = 'region';

    public const DOMAIN_PLATFORM = 'platform';

    /**
     * @return array<string, string>
     */
    public static function portalLabels(): array
    {
        return [
            self::PORTAL_COOPERATIVE => 'Panel Koperasi',
            self::PORTAL_DINAS => 'Panel Dinas',
            self::PORTAL_PIMPINAN => 'Portal Pimpinan',
            self::PORTAL_OPS => 'Portal Ops',
            self::PORTAL_SHARED => 'Bersama / Profil',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function domainLabels(): array
    {
        return [
            self::DOMAIN_MEMBERSHIP => 'Keanggotaan & pengguna',
            self::DOMAIN_SAVINGS => 'Simpanan',
            self::DOMAIN_PROGRAM => 'Program tabungan',
            self::DOMAIN_LOANS => 'Pinjaman',
            self::DOMAIN_STORE => 'Toko & POS',
            self::DOMAIN_COURIER => 'Kurir / driver',
            self::DOMAIN_FINANCE => 'Keuangan / akuntansi',
            self::DOMAIN_SHU => 'Sisa Hasil Usaha (SHU)',
            self::DOMAIN_COOPERATIVE => 'Koperasi & pembinaan',
            self::DOMAIN_REGION => 'Wilayah',
            self::DOMAIN_PLATFORM => 'Platform / ops',
        ];
    }

    /**
     * @return list<string>
     */
    public static function portalsForAudience(?RoleAudience $audience): array
    {
        return match ($audience) {
            RoleAudience::Cooperative => [
                self::PORTAL_COOPERATIVE,
                self::PORTAL_SHARED,
            ],
            RoleAudience::Platform => [
                self::PORTAL_DINAS,
                self::PORTAL_PIMPINAN,
                self::PORTAL_SHARED,
            ],
            RoleAudience::Ops => [
                self::PORTAL_OPS,
                self::PORTAL_COOPERATIVE,
                self::PORTAL_DINAS,
                self::PORTAL_PIMPINAN,
                self::PORTAL_SHARED,
            ],
            default => [
                self::PORTAL_COOPERATIVE,
                self::PORTAL_DINAS,
                self::PORTAL_PIMPINAN,
                self::PORTAL_OPS,
                self::PORTAL_SHARED,
            ],
        };
    }

    /**
     * @return list<string>
     */
    public static function domainsForAudience(?RoleAudience $audience): array
    {
        return match ($audience) {
            RoleAudience::Cooperative => [
                self::DOMAIN_MEMBERSHIP,
                self::DOMAIN_SAVINGS,
                self::DOMAIN_PROGRAM,
                self::DOMAIN_LOANS,
                self::DOMAIN_STORE,
                self::DOMAIN_COURIER,
                self::DOMAIN_FINANCE,
                self::DOMAIN_SHU,
                self::DOMAIN_COOPERATIVE,
            ],
            RoleAudience::Platform => [
                self::DOMAIN_MEMBERSHIP,
                self::DOMAIN_COOPERATIVE,
                self::DOMAIN_REGION,
                self::DOMAIN_PLATFORM,
            ],
            RoleAudience::Ops => array_keys(self::domainLabels()),
            default => array_keys(self::domainLabels()),
        };
    }

    public static function portalForClass(string $fqcn): string
    {
        return match (true) {
            str_contains($fqcn, '\\Filament\\Pimpinan\\') => self::PORTAL_PIMPINAN,
            str_contains($fqcn, '\\Filament\\Ops\\') => self::PORTAL_OPS,
            str_contains($fqcn, '\\Filament\\Superadmin\\'),
            str_contains($fqcn, '\\Filament\\SuperadminUmum\\') => self::PORTAL_DINAS,
            str_contains($fqcn, '\\FilamentBreezy\\'),
            str_ends_with($fqcn, '\\MyProfilePage') => self::PORTAL_SHARED,
            str_contains($fqcn, '\\FilamentLogViewer\\'),
            str_contains($fqcn, '\\FilamentSpatieLaravelBackup\\'),
            str_contains($fqcn, '\\FilamentSpatieLaravelHealth\\') => self::PORTAL_OPS,
            default => self::PORTAL_COOPERATIVE,
        };
    }

    /**
     * Grouping tab Halaman. Laporan yang digabung di Sumber Daya tidak ditampilkan di sini.
     */
    public static function pageGroupForClass(string $fqcn): string
    {
        $base = class_basename($fqcn);

        // Ditampilkan lewat resourceExtraPermissionOptions di tab Sumber Daya.
        if (in_array($base, [
            'BalanceSheetReport',
            'EquityStatementReport',
            'IncomeStatementReport',
            'SavingReport',
        ], true)) {
            return '';
        }

        return self::portalForClass($fqcn);
    }

    /**
     * Label section tab Halaman (portal + permission non-resource tersisa).
     *
     * @return array<string, string>
     */
    public static function pageSectionLabels(): array
    {
        return [
            self::PORTAL_COOPERATIVE => 'Panel Koperasi',
            self::PORTAL_DINAS => 'Panel Dinas',
            self::PORTAL_PIMPINAN => 'Portal Pimpinan',
            self::PORTAL_OPS => 'Portal Ops',
            self::PORTAL_SHARED => 'Bersama / Profil',
        ];
    }

    public static function isPageGroupVisibleForAudience(string $group, ?RoleAudience $audience): bool
    {
        if (array_key_exists($group, self::portalLabels())) {
            return in_array($group, self::portalsForAudience($audience), true);
        }

        return in_array($group, self::domainsForAudience($audience), true);
    }

    public static function domainForResource(string $fqcn, ?string $model = null): string
    {
        $modelName = $model ?: class_basename(str_replace('Resource', '', class_basename($fqcn)));

        return match (true) {
            in_array($modelName, ['Member', 'MemberResignation', 'Agency', 'User'], true) => self::DOMAIN_MEMBERSHIP,
            in_array($modelName, [
                'SavingAccount',
                'SavingObligation',
                'SavingTransaction',
                'SavingType',
                'SavingWithdrawal',
            ], true) => self::DOMAIN_SAVINGS,
            in_array($modelName, [
                'Partner',
                'ProgramAccount',
                'ProgramObligation',
                'ProgramPackage',
                'ProgramTransaction',
                'ProgramType',
            ], true) => self::DOMAIN_PROGRAM,
            str_starts_with($modelName, 'Loan') => self::DOMAIN_LOANS,
            in_array($modelName, [
                'Product',
                'ProductCategory',
                'Inventory',
                'PosTransaction',
                'PosShift',
                'Order',
                'Store',
                'DeliverySetting',
                'PrinterSetting',
                'PaymentMethod',
            ], true) => self::DOMAIN_STORE,
            in_array($modelName, [
                'Courier',
                'CourierWallet',
                'CourierWithdrawal',
            ], true) => self::DOMAIN_COURIER,
            in_array($modelName, [
                'JournalEntry',
                'FixedAsset',
            ], true) => self::DOMAIN_FINANCE,
            str_starts_with($modelName, 'Shu') => self::DOMAIN_SHU,
            in_array($modelName, [
                'Cooperative',
                'CooperativeDocumentType',
                'ReportingPeriod',
                'Article',
                'CourierEducationContent',
                'ChartOfAccount',
                'Activity',
            ], true),
            str_contains($fqcn, 'FilamentLogger') => self::DOMAIN_COOPERATIVE,
            in_array($modelName, ['Province', 'Regency', 'District', 'Village'], true) => self::DOMAIN_REGION,
            str_contains($fqcn, '\\Filament\\Superadmin\\'),
            str_ends_with($fqcn, '\\Roles\\RoleResource'),
            str_starts_with($modelName, 'Simkopdes'),
            $modelName === 'Role' => self::DOMAIN_PLATFORM,
            default => self::DOMAIN_COOPERATIVE,
        };
    }

    /**
     * Label section resource di UI Shield: utamakan label navigasi Indonesia.
     */
    public static function resourceSectionLabel(string $fqcn, ?string $modelFallback = null): string
    {
        if (class_exists($fqcn) && is_subclass_of($fqcn, \Filament\Resources\Resource::class)) {
            $navigationLabel = trim((string) $fqcn::getNavigationLabel());

            if ($navigationLabel !== '' && $navigationLabel !== 'Role') {
                return $navigationLabel;
            }

            $plural = trim((string) $fqcn::getPluralModelLabel());

            if ($plural !== '' && ! preg_match('/^[A-Z][a-zA-Z0-9]+$/', $plural)) {
                return $plural;
            }
        }

        $fallback = $modelFallback ?: class_basename(str_replace('Resource', '', class_basename($fqcn)));

        return match ($fallback) {
            'Role' => 'Peran',
            default => (string) str($fallback)->headline(),
        };
    }

    /**
     * @return array<string, array<string, string>> section => [permission => label]
     */
    public static function groupedPageOptions(): array
    {
        $grouped = [];

        foreach (FilamentShield::getPages() ?? [] as $entity) {
            $fqcn = (string) ($entity['pageFqcn'] ?? '');
            $permissions = $entity['permissions'] ?? [];

            if ($fqcn === '' || $permissions === []) {
                continue;
            }

            $group = self::pageGroupForClass($fqcn);

            if ($group === '') {
                continue;
            }

            foreach ($permissions as $key => $label) {
                $grouped[$group][(string) $key] = (string) $label;
            }
        }

        foreach (self::pageExtraPermissionOptions() as $group => $options) {
            foreach ($options as $key => $label) {
                $grouped[$group][(string) $key] = (string) $label;
            }
        }

        foreach ($grouped as $group => $options) {
            asort($grouped[$group]);
        }

        return $grouped;
    }

    /**
     * @return array<string, array<string, string>> portal => [permission => label]
     */
    public static function groupedWidgetOptions(): array
    {
        return self::groupEntities(FilamentShield::getWidgets() ?? [], 'widgetFqcn');
    }

    /**
     * @return array<string, list<array<string, mixed>>> domain => list of Shield resource entities
     */
    public static function groupedResourceEntities(): array
    {
        $grouped = [];

        foreach (FilamentShield::getResources() ?? [] as $entity) {
            $fqcn = (string) ($entity['resourceFqcn'] ?? '');

            if ($fqcn === '') {
                continue;
            }

            $domain = self::domainForResource($fqcn, isset($entity['model']) ? (string) $entity['model'] : null);
            $grouped[$domain][] = $entity;
        }

        foreach ($grouped as $domain => $entities) {
            usort(
                $grouped[$domain],
                fn (array $left, array $right): int => strnatcasecmp(
                    (string) ($left['model'] ?? $left['resourceFqcn'] ?? ''),
                    (string) ($right['model'] ?? $right['resourceFqcn'] ?? ''),
                )
            );
        }

        return $grouped;
    }

    /**
     * @return array<string, string>
     */
    public static function customPermissionOptions(): array
    {
        return FilamentShield::getCustomPermissions(true) ?? [];
    }

    /**
     * Laporan Simpanan Anggota (Page) — digabung di Sumber Daya / Simpanan.
     *
     * @return array<string, string>
     */
    public static function savingsReportPermissionOptions(): array
    {
        return self::pagePermissionOptionsByBasenames(['SavingReport']);
    }

    /**
     * Laporan keuangan (page + custom) — digabung di Sumber Daya / Keuangan.
     *
     * @return array<string, string>
     */
    public static function financeModulePermissionOptions(): array
    {
        return [
            ...self::pagePermissionOptionsByBasenames([
                'BalanceSheetReport',
                'EquityStatementReport',
                'IncomeStatementReport',
            ]),
            ...self::financeReportPermissionOptions(),
        ];
    }

    /**
     * Permission non-resource yang digabung ke section domain di tab Sumber Daya.
     *
     * @return array<string, array<string, string>>
     */
    public static function resourceExtraPermissionOptions(): array
    {
        return array_filter([
            self::DOMAIN_SAVINGS => self::savingsReportPermissionOptions(),
            self::DOMAIN_STORE => [...self::storeOperationPermissionOptions(), ...self::memberCreditPermissionOptions(), ...self::consignmentPermissionOptions()],
            self::DOMAIN_FINANCE => self::financeModulePermissionOptions(),
            self::DOMAIN_COOPERATIVE => self::dinasInputPermissionOptions(),
        ]);
    }

    /**
     * @param  list<string>  $basenames
     * @return array<string, string>
     */
    public static function pagePermissionOptionsByBasenames(array $basenames): array
    {
        $wanted = array_fill_keys($basenames, true);
        $picked = [];

        foreach (FilamentShield::getPages() ?? [] as $entity) {
            $fqcn = (string) ($entity['pageFqcn'] ?? '');
            $base = class_basename($fqcn);

            if ($fqcn === '' || ! isset($wanted[$base])) {
                continue;
            }

            foreach ($entity['permissions'] ?? [] as $key => $label) {
                $picked[(string) $key] = (string) $label;
            }
        }

        return $picked;
    }

    /**
     * Input dinas di tab profil KDKMP (bukan Filament Resource, hanya relation manager).
     * Harus tampil di form Roles agar sync tidak menghapus assignment seeder.
     *
     * @return array<string, string>
     */
    public static function dinasInputPermissionOptions(): array
    {
        $actions = [
            'ViewAny' => 'Lihat semua',
            'View' => 'Lihat',
            'Create' => 'Buat',
            'Update' => 'Ubah',
            'Delete' => 'Hapus',
        ];

        $subjects = [
            'CooperativeDocument' => 'Dokumen / arsip KDKMP',
            'CooperativeMonitoring' => 'Monitoring / monev (BA LHP)',
            'CooperativePerformanceAssessment' => 'Kinerja MVP / KKPKK',
        ];

        $options = [];

        foreach ($subjects as $subject => $label) {
            foreach ($actions as $action => $actionLabel) {
                $options["{$action}:{$subject}"] = "{$actionLabel}: {$label}";
            }
        }

        // Monitoring dua arah: akun koperasi mengunggah bukti tindak lanjut rekomendasi.
        $options['Submit:CooperativeMonitoringFinding'] = 'Unggah bukti tindak lanjut monitoring (akun koperasi)';

        return $options;
    }

    /**
     * Laporan keuangan custom (resource tanpa model Eloquent).
     *
     * @return array<string, string>
     */
    public static function financeReportPermissionOptions(): array
    {
        return self::pickCustomPermissions([
            'ViewAny:CashFlowReport',
            'ViewAny:GeneralLedgerReport',
            'ViewAny:TrialBalanceReport',
        ]);
    }

    /**
     * Izin kerja toko di luar CRUD resource. Harus di Toko & POS agar peran koperasi bisa mengaturnya.
     *
     * @return array<string, string>
     */
    public static function storeOperationPermissionOptions(): array
    {
        return self::pickCustomPermissions([
            ProductPolicy::VIEW_STOCK_CARD_PERMISSION,
            PosTransactionPolicy::REFUND_PERMISSION,
            PosShiftPolicy::FORCE_CLOSE_PERMISSION,
            'DeleteAny:PosTransaction',
            'DeleteAny:Order',
        ]);
    }

    /**
     * Belanja kredit anggota (menu Piutang Anggota) — digabung di Sumber Daya / Toko & POS.
     * Resource piutang dikecualikan dari Shield, jadi tanpa section ini peran koperasi tidak bisa diberi aksesnya.
     *
     * @return array<string, string>
     */
    public static function memberCreditPermissionOptions(): array
    {
        return self::relabelCustomPermissions([
            MemberCreditService::PERMISSION_VIEW_REPORT => 'Lihat laporan',
            MemberCreditService::PERMISSION_SELL => 'Jual kredit',
            MemberCreditService::PERMISSION_APPROVE_OVER_LIMIT => 'Setujui lewat limit',
            MemberCreditService::PERMISSION_MANAGE_LIMIT => 'Atur limit',
            MemberCreditService::PERMISSION_RECEIVE_PAYMENT => 'Terima pelunasan',
            MemberCreditService::PERMISSION_CANCEL_PAYMENT => 'Batalkan pelunasan',
            MemberCreditService::PERMISSION_WRITE_OFF => 'Hapus buku piutang',
        ]);
    }

    /**
     * Barang titipan (menu Konsinyasi). Resource-nya juga dikecualikan dari Shield.
     *
     * @return array<string, string>
     */
    public static function consignmentPermissionOptions(): array
    {
        return self::relabelCustomPermissions([
            ConsignmentAccess::PERMISSION_VIEW_REPORT => 'Lihat laporan',
            ConsignmentAccess::PERMISSION_RECEIVE => 'Terima & hitung barang',
            ConsignmentAccess::PERMISSION_MANAGE_TERMS => 'Atur supplier, barang & harga',
            ConsignmentAccess::PERMISSION_RETURN => 'Catat retur',
            ConsignmentAccess::PERMISSION_SETTLE => 'Bayar penitip',
            ConsignmentAccess::PERMISSION_CANCEL_SETTLEMENT => 'Batalkan pembayaran',
        ]);
    }

    /**
     * Permission sensitif activity log (cakupan per koperasi).
     *
     * @return array<string, string>
     */
    public static function activitySensitivePermissionOptions(): array
    {
        return self::pickCustomPermissions([
            'ViewSensitiveData:Activity',
        ]);
    }

    /**
     * Permission operasional platform (backup, dll.).
     *
     * @return array<string, string>
     */
    public static function opsCustomPermissionOptions(): array
    {
        $excluded = [
            ...array_keys(self::financeReportPermissionOptions()),
            ...array_keys(self::activitySensitivePermissionOptions()),
            ...array_keys(self::memberCreditPermissionOptions()),
            ...array_keys(self::consignmentPermissionOptions()),
            ...array_keys(self::storeOperationPermissionOptions()),
        ];

        return collect(self::customPermissionOptions())
            ->reject(fn (string $label, string $key): bool => in_array($key, $excluded, true))
            ->all();
    }

    /**
     * Permission non-resource yang tetap di tab Halaman.
     *
     * @return array<string, array<string, string>> section => [permission => label]
     */
    public static function pageExtraPermissionOptions(): array
    {
        return [];
    }

    /**
     * Permission keys yang disembunyikan untuk audiens tertentu (page/widget/resource/custom).
     *
     * @return list<string>
     */
    public static function hiddenPermissionKeysForAudience(?RoleAudience $audience): array
    {
        $visiblePortals = self::portalsForAudience($audience);
        $visibleDomains = self::domainsForAudience($audience);
        $hidden = [];

        foreach (self::groupedPageOptions() as $group => $options) {
            if (! self::isPageGroupVisibleForAudience($group, $audience)) {
                array_push($hidden, ...array_keys($options));
            }
        }

        foreach (self::groupedWidgetOptions() as $portal => $options) {
            if (! in_array($portal, $visiblePortals, true)) {
                array_push($hidden, ...array_keys($options));
            }
        }

        foreach (self::groupedResourceEntities() as $domain => $entities) {
            if (in_array($domain, $visibleDomains, true)) {
                continue;
            }

            foreach ($entities as $entity) {
                $fqcn = (string) ($entity['resourceFqcn'] ?? '');

                if ($fqcn === '') {
                    continue;
                }

                array_push(
                    $hidden,
                    ...array_keys(FilamentShield::getResourcePermissionsWithLabels($fqcn) ?? [])
                );
            }
        }

        foreach (self::resourceExtraPermissionOptions() as $domain => $options) {
            if (! in_array($domain, $visibleDomains, true)) {
                array_push($hidden, ...array_keys($options));
            }
        }

        // Custom activity sensitif tidak ditampilkan di form (cukup resource Catatan Aktivitas).
        // Pertahankan assignment lama agar tidak terhapus saat save.
        array_push($hidden, ...array_keys(self::activitySensitivePermissionOptions()));

        if ($audience !== RoleAudience::Ops && $audience !== null) {
            array_push($hidden, ...array_keys(self::opsCustomPermissionOptions()));
        }

        return array_values(array_unique($hidden));
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private static function pickCustomPermissions(array $keys): array
    {
        $all = self::customPermissionOptions();
        $picked = [];

        foreach ($keys as $key) {
            if (array_key_exists($key, $all)) {
                $picked[$key] = $all[$key];
            }
        }

        return $picked;
    }

    /**
     * Label pendek untuk kotak yang judulnya sudah menyebut nama menu.
     *
     * @param  array<string, string>  $labels  [permission => label]
     * @return array<string, string>
     */
    private static function relabelCustomPermissions(array $labels): array
    {
        return array_intersect_key($labels, self::customPermissionOptions());
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $entities
     * @return array<string, array<string, string>>
     */
    private static function groupEntities(array $entities, string $fqcnKey): array
    {
        $grouped = [];

        foreach ($entities as $entity) {
            $fqcn = (string) ($entity[$fqcnKey] ?? '');
            $permissions = $entity['permissions'] ?? [];

            if ($fqcn === '' || $permissions === []) {
                continue;
            }

            $portal = self::portalForClass($fqcn);

            foreach ($permissions as $key => $label) {
                $grouped[$portal][(string) $key] = (string) $label;
            }
        }

        foreach ($grouped as $portal => $options) {
            asort($grouped[$portal]);
        }

        return $grouped;
    }
}
