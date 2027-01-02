<?php

use App\Filament\Ops\Pages\Backups;
use App\Filament\Pages\Consignment\ConsignmentReport;
use App\Filament\Resources\Agencies\AgencyResource;
use App\Filament\Resources\CashFlowReports\CashFlowReportResource;
use App\Filament\Resources\Consignments\Counts\ConsignmentCountResource;
use App\Filament\Resources\Consignments\Receipts\ConsignmentReceiptResource;
use App\Filament\Resources\Consignments\Returns\ConsignmentReturnResource;
use App\Filament\Resources\Consignments\Settlements\ConsignmentSettlementResource;
use App\Filament\Resources\Consignments\Suppliers\SupplierResource;
use App\Filament\Resources\GeneralLedgerReports\GeneralLedgerReportResource;
use App\Filament\Resources\MemberReceivablePayments\MemberReceivablePaymentResource;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use App\Filament\Resources\PosShifts\PosShiftResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\TrialBalanceReports\TrialBalanceReportResource;
use App\Filament\Superadmin\Resources\AdminVerifications\AdminVerificationResource;
use Filament\Pages\Dashboard;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use ShuvroRoy\FilamentSpatieLaravelHealth\Pages\HealthCheckResults;

return [

    /*
    |--------------------------------------------------------------------------
    | Shield Resource
    |--------------------------------------------------------------------------
    |
    | Here you may configure the built-in role management resource. You can
    | customize the URL, choose whether to show model paths, group it under
    | a cluster, and decide which permission tabs to display.
    |
    */

    'shield_resource' => [
        'slug' => 'shield/roles',
        'show_model_path' => false,
        'cluster' => null,
        'tabs' => [
            'pages' => true,
            'widgets' => true,
            'resources' => true,
            'custom_permissions' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Multi-Tenancy
    |--------------------------------------------------------------------------
    |
    | When your application supports teams, Shield will automatically detect
    | and configure the tenant model during setup. This enables tenant-scoped
    | roles and permissions throughout your application.
    |
    */

    'tenant_model' => 'App\Models\Cooperative',

    /*
    |--------------------------------------------------------------------------
    | User Model
    |--------------------------------------------------------------------------
    |
    | This value contains the class name of your user model. This model will
    | be used for role assignments and must implement the HasRoles trait
    | provided by the Spatie\Permission package.
    |
    */

    'auth_provider_model' => 'App\\Models\\User',

    /*
    |--------------------------------------------------------------------------
    | Super Admin
    |--------------------------------------------------------------------------
    |
    | Here you may define a super admin that has unrestricted access to your
    | application. You can choose to implement this via Laravel's gate system
    | or as a traditional role with all permissions explicitly assigned.
    |
    */

    'super_admin' => [
        'enabled' => true,
        'name' => 'super_admin',
        'define_via_gate' => false,
        'intercept_gate' => 'before',
    ],

    /*
    |--------------------------------------------------------------------------
    | Panel User
    |--------------------------------------------------------------------------
    |
    | When enabled, Shield will create a basic panel user role that can be
    | assigned to users who should have access to your Filament panels but
    | don't need any specific permissions beyond basic authentication.
    |
    */

    'panel_user' => [
        'enabled' => true,
        'name' => 'panel_user',
    ],

    /*
    |--------------------------------------------------------------------------
    | Permission Builder
    |--------------------------------------------------------------------------
    |
    | You can customize how permission keys are generated to match your
    | preferred naming convention and organizational standards. Shield uses
    | these settings when creating permission names from your resources.
    |
    | Supported formats: snake, kebab, pascal, camel, upper_snake, lower_snake
    |
    */

    'permissions' => [
        'separator' => ':',
        'case' => 'pascal',
        'generate' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Policies
    |--------------------------------------------------------------------------
    |
    | Shield can automatically generate Laravel policies for your resources.
    | When merge is enabled, the methods below will be combined with any
    | resource-specific methods you define in the resources section.
    |
    */

    'policies' => [
        'path' => app_path('Policies'),
        'merge' => true,
        'generate' => true,
        'methods' => [
            'viewAny',
            'view',
            'create',
            'update',
            'delete',
            'restore',
            'forceDelete',
            'forceDeleteAny',
            'restoreAny',
            'replicate',
            'reorder',
        ],
        'single_parameter_methods' => [
            'viewAny',
            'create',
            'deleteAny',
            'forceDeleteAny',
            'restoreAny',
            'reorder',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Localization
    |--------------------------------------------------------------------------
    |
    | Shield supports multiple languages out of the box. When enabled, you
    | can provide translated labels for permissions to create a more
    | localized experience for your international users.
    |
    */

    'localization' => [
        'enabled' => false,
        'key' => 'filament-shield::filament-shield',
    ],

    /*
    |--------------------------------------------------------------------------
    | Resources
    |--------------------------------------------------------------------------
    |
    | Here you can fine-tune permissions for specific Filament resources.
    | Use the 'manage' array to override the default policy methods for
    | individual resources, giving you granular control over permissions.
    |
    */

    'resources' => [
        'subject' => 'model',
        'manage' => [
            RoleResource::class => [
                'viewAny',
                'view',
                'create',
                'update',
                'delete',
            ],
            AgencyResource::class => [
                'viewAny',
                'view',
                'create',
                'update',
                'delete',
            ],
            // Shift hanya dibuat/ditutup dari layar kasir; pengelola cukup melihat dan menutup paksa.
            PosShiftResource::class => [
                'viewAny',
                'view',
            ],
        ],
        'exclude' => [
            CashFlowReportResource::class,
            GeneralLedgerReportResource::class,
            TrialBalanceReportResource::class,
            AdminVerificationResource::class,
            // Belanja kredit anggota memakai izin khusus *:MemberCredit di bawah.
            MemberReceivableResource::class,
            MemberReceivablePaymentResource::class,
            // Barang titipan memakai izin khusus *:Consignment di bawah.
            ConsignmentCountResource::class,
            ConsignmentReceiptResource::class,
            ConsignmentReturnResource::class,
            ConsignmentSettlementResource::class,
            SupplierResource::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Pages
    |--------------------------------------------------------------------------
    |
    | Most Filament pages only require view permissions. Pages listed in the
    | exclude array will be skipped during permission generation and won't
    | appear in your role management interface.
    |
    */

    'pages' => [
        'subject' => 'class',
        'prefix' => 'view',
        'exclude' => [
            Dashboard::class,
            // Hanya terdaftar di panel superadmin; hindari Shield memanggil plugin di panel lain.
            HealthCheckResults::class,
            Backups::class,
            // Barang titipan memakai izin khusus *:Consignment.
            ConsignmentReport::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Widgets
    |--------------------------------------------------------------------------
    |
    | Like pages, widgets typically only need view permissions. Add widgets
    | to the exclude array if you don't want them to appear in your role
    | management interface.
    |
    */

    'widgets' => [
        'subject' => 'class',
        'prefix' => 'view',
        'exclude' => [
            AccountWidget::class,
            FilamentInfoWidget::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Permissions
    |--------------------------------------------------------------------------
    |
    | Sometimes you need permissions that don't map to resources, pages, or
    | widgets. Define any custom permissions here and they'll be available
    | when editing roles in your application.
    |
    */

    'custom_permissions' => [
        'ViewAny:CashFlowReport' => 'Lihat Laporan Arus Kas',
        'ViewAny:GeneralLedgerReport' => 'Lihat Buku Besar',
        'ViewAny:TrialBalanceReport' => 'Lihat Neraca Saldo',
        'ViewSensitiveData:Activity' => 'Lihat data sensitif log aktivitas',
        'ForceClose:PosShift' => 'Tutup paksa shift kasir',
        'ViewStockCard:Product' => 'Lihat kartu stok produk',
        'Refund:PosTransaction' => 'Proses return transaksi kasir',
        'DeleteAny:PosTransaction' => 'Hapus massal transaksi kasir',
        'DeleteAny:Order' => 'Hapus massal pesanan',
        'SellOnCredit:MemberCredit' => 'Menjual secara kredit kepada anggota (dalam limit)',
        'ApproveOverLimit:MemberCredit' => 'Menyetujui belanja kredit melewati limit',
        'ManageLimit:MemberCredit' => 'Mengatur limit kredit anggota',
        'ReceivePayment:MemberCredit' => 'Menerima pelunasan kredit anggota',
        'CancelPayment:MemberCredit' => 'Membatalkan pelunasan kredit anggota',
        'WriteOff:MemberCredit' => 'Menghapus buku piutang anggota',
        'ViewReport:MemberCredit' => 'Melihat laporan piutang anggota',
        'Receive:Consignment' => 'Menerima dan menghitung barang titipan',
        'ManageTerms:Consignment' => 'Mendaftarkan barang titipan serta mengatur harga dan komisinya',
        'Return:Consignment' => 'Mencatat Retur Konsinyasi',
        'Settle:Consignment' => 'Membayar penitip',
        'CancelSettlement:Consignment' => 'Membatalkan pembayaran penitip',
        'ViewReport:Consignment' => 'Melihat laporan barang titipan',
        'Approve:User' => 'Menyetujui akun pengguna',
        'Reject:User' => 'Menolak akun pengguna',
        'create-backup' => 'Buat cadangan aplikasi',
        'download-backup' => 'Unduh cadangan aplikasi',
        'delete-backup' => 'Hapus cadangan aplikasi',
    ],

    /*
    |--------------------------------------------------------------------------
    | Entity Discovery
    |--------------------------------------------------------------------------
    |
    | By default, Shield only looks for entities in your default Filament
    | panel. Enable these options if you're using multiple panels and want
    | Shield to discover entities across all of them.
    |
    */

    'discovery' => [
        'discover_all_resources' => true,
        'discover_all_widgets' => true,
        'discover_all_pages' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Role Policy
    |--------------------------------------------------------------------------
    |
    | Shield can automatically register a policy for role management itself.
    | This lets you control who can manage roles using Laravel's built-in
    | authorization system. Requires a RolePolicy class in your app.
    |
    */

    'register_role_policy' => true,

];
