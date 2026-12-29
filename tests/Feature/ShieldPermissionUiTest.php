<?php

use App\Enums\RoleAudience;
use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Services\MemberCreditService;
use App\Support\Shield\ShieldPermissionUi;

it('mengelompokkan page pimpinan ke portal pimpinan', function () {
    $grouped = ShieldPermissionUi::groupedPageOptions();

    expect($grouped[ShieldPermissionUi::PORTAL_PIMPINAN] ?? [])
        ->toHaveKey('View:KkpkkOverview')
        ->and($grouped[ShieldPermissionUi::PORTAL_COOPERATIVE] ?? [])
        ->toHaveKey('View:Pos')
        ->and($grouped[ShieldPermissionUi::PORTAL_COOPERATIVE] ?? [])
        ->not->toHaveKey('View:SavingReport')
        ->and($grouped[ShieldPermissionUi::PORTAL_COOPERATIVE] ?? [])
        ->not->toHaveKey('View:BalanceSheetReport')
        ->and($grouped[ShieldPermissionUi::PORTAL_COOPERATIVE] ?? [])
        ->not->toHaveKey('View:IncomeStatementReport')
        ->and($grouped[ShieldPermissionUi::DOMAIN_FINANCE] ?? [])
        ->toBeEmpty()
        ->and($grouped[ShieldPermissionUi::DOMAIN_SHU] ?? [])
        ->toBeEmpty()
        ->and($grouped[ShieldPermissionUi::DOMAIN_COOPERATIVE] ?? [])
        ->toBeEmpty()
        ->and($grouped[ShieldPermissionUi::PORTAL_DINAS] ?? [])
        ->toHaveKey('View:LocationsMapPage');
});

it('audiens cooperative tidak melihat permission page pimpinan', function () {
    $hidden = ShieldPermissionUi::hiddenPermissionKeysForAudience(RoleAudience::Cooperative);

    expect($hidden)->toContain('View:KkpkkOverview')
        ->and($hidden)->toContain('View:LocationsMapPage')
        ->and($hidden)->not->toContain('View:Pos')
        ->and($hidden)->not->toContain('View:BalanceSheetReport')
        ->and($hidden)->not->toContain('View:IncomeStatementReport')
        ->and($hidden)->not->toContain('View:SavingReport');
});

it('audiens platform melihat dinas dan pimpinan saja', function () {
    $portals = ShieldPermissionUi::portalsForAudience(RoleAudience::Platform);

    expect($portals)->toContain(ShieldPermissionUi::PORTAL_DINAS)
        ->and($portals)->toContain(ShieldPermissionUi::PORTAL_PIMPINAN)
        ->and($portals)->not->toContain(ShieldPermissionUi::PORTAL_COOPERATIVE)
        ->and($portals)->not->toContain(ShieldPermissionUi::PORTAL_OPS);
});

it('mengelompokkan resource ke domain bisnis', function () {
    $grouped = ShieldPermissionUi::groupedResourceEntities();

    $modelsIn = fn (string $domain): array => collect($grouped[$domain] ?? [])
        ->pluck('model')
        ->all();

    expect($modelsIn(ShieldPermissionUi::DOMAIN_MEMBERSHIP))->toContain('Member', 'User')
        ->and($modelsIn(ShieldPermissionUi::DOMAIN_SAVINGS))->toContain('SavingAccount', 'SavingType')
        ->and(ShieldPermissionUi::resourceExtraPermissionOptions()[ShieldPermissionUi::DOMAIN_SAVINGS] ?? [])
        ->toHaveKey('View:SavingReport')
        ->and($modelsIn(ShieldPermissionUi::DOMAIN_PROGRAM))->toContain('ProgramAccount', 'ProgramType', 'Partner')
        ->and($modelsIn(ShieldPermissionUi::DOMAIN_LOANS))->toContain('Loan')
        ->and($modelsIn(ShieldPermissionUi::DOMAIN_STORE))->toContain('Product', 'PosTransaction')
        ->and($modelsIn(ShieldPermissionUi::DOMAIN_COURIER))->toContain('Courier', 'CourierWallet')
        ->and($modelsIn(ShieldPermissionUi::DOMAIN_FINANCE))->toContain('JournalEntry', 'FixedAsset')
        ->and(ShieldPermissionUi::resourceExtraPermissionOptions()[ShieldPermissionUi::DOMAIN_FINANCE] ?? [])
        ->toHaveKeys([
            'View:BalanceSheetReport',
            'View:EquityStatementReport',
            'View:IncomeStatementReport',
            'ViewAny:CashFlowReport',
            'ViewAny:GeneralLedgerReport',
            'ViewAny:TrialBalanceReport',
        ])
        ->and($modelsIn(ShieldPermissionUi::DOMAIN_SHU))->toContain('ShuPeriod', 'ShuDistribution', 'ShuAllocationType')
        ->and($modelsIn(ShieldPermissionUi::DOMAIN_COOPERATIVE))->toContain('Cooperative', 'Activity')
        ->and(ShieldPermissionUi::resourceExtraPermissionOptions()[ShieldPermissionUi::DOMAIN_COOPERATIVE] ?? [])
        ->toHaveKeys([
            'ViewAny:CooperativeDocument',
            'Create:CooperativeDocument',
            'ViewAny:CooperativeMonitoring',
            'Create:CooperativeMonitoring',
            'ViewAny:CooperativePerformanceAssessment',
            'Create:CooperativePerformanceAssessment',
        ])
        ->and($modelsIn(ShieldPermissionUi::DOMAIN_PLATFORM))->toContain('Role', 'SimkopdesOutbox')
        ->and($modelsIn(ShieldPermissionUi::DOMAIN_PLATFORM))->not->toContain('Activity')
        ->and($modelsIn(ShieldPermissionUi::DOMAIN_REGION))->toContain('Province', 'Village');
});

it('audiens cooperative menyembunyikan resource wilayah dan platform', function () {
    $hidden = ShieldPermissionUi::hiddenPermissionKeysForAudience(RoleAudience::Cooperative);

    expect($hidden)->toContain('ViewAny:Province')
        ->and($hidden)->toContain('ViewAny:Role')
        ->and($hidden)->toContain('CreateBackup')
        ->and($hidden)->not->toContain('ViewAny:Member')
        ->and($hidden)->not->toContain('ViewAny:Loan')
        ->and($hidden)->not->toContain('ViewAny:Activity')
        ->and($hidden)->not->toContain('ViewAny:CashFlowReport')
        ->and($hidden)->not->toContain('ViewAny:GeneralLedgerReport')
        ->and($hidden)->not->toContain('ViewAny:TrialBalanceReport');
});

it('laporan keuangan digabung di sumber daya bukan tab sistem ops', function () {
    $financeExtras = ShieldPermissionUi::resourceExtraPermissionOptions()[ShieldPermissionUi::DOMAIN_FINANCE] ?? [];
    $pages = ShieldPermissionUi::groupedPageOptions();
    $ops = ShieldPermissionUi::opsCustomPermissionOptions();

    expect($financeExtras)->toHaveKeys([
        'ViewAny:CashFlowReport',
        'ViewAny:GeneralLedgerReport',
        'ViewAny:TrialBalanceReport',
        'View:IncomeStatementReport',
    ])
        ->and($pages[ShieldPermissionUi::DOMAIN_FINANCE] ?? [])->toBeEmpty()
        ->and($ops)->not->toHaveKey('ViewAny:CashFlowReport')
        ->and($ops)->toHaveKey('CreateBackup');
});

it('audiens platform tidak menyembunyikan izin input dinas di form roles', function () {
    $hidden = ShieldPermissionUi::hiddenPermissionKeysForAudience(RoleAudience::Platform);

    expect($hidden)->not->toContain('Create:CooperativeMonitoring')
        ->and($hidden)->not->toContain('Create:CooperativePerformanceAssessment')
        ->and($hidden)->not->toContain('Create:CooperativeDocument');
});

it('audiens platform hanya melihat domain pembinaan/wilayah/platform', function () {
    $domains = ShieldPermissionUi::domainsForAudience(RoleAudience::Platform);

    expect($domains)->toContain(ShieldPermissionUi::DOMAIN_COOPERATIVE)
        ->and($domains)->toContain(ShieldPermissionUi::DOMAIN_REGION)
        ->and($domains)->toContain(ShieldPermissionUi::DOMAIN_PLATFORM)
        ->and($domains)->not->toContain(ShieldPermissionUi::DOMAIN_LOANS)
        ->and($domains)->not->toContain(ShieldPermissionUi::DOMAIN_STORE);
});

it('label section resource memakai bahasa Indonesia', function () {
    expect(ShieldPermissionUi::resourceSectionLabel(
        MemberResource::class,
        'Member',
    ))->toBe('Data Anggota')
        ->and(ShieldPermissionUi::resourceSectionLabel(
            RoleResource::class,
            'Role',
        ))->toBe('Peran')
        ->and(ShieldPermissionUi::resourceSectionLabel(
            LoanResource::class,
            'Loan',
        ))->toBe('Pengajuan Pinjaman');
});

it('config shield menyembunyikan model path', function () {
    expect(config('filament-shield.shield_resource.show_model_path'))->toBeFalse();
});

it('permission unggah bukti tindak lanjut tampil di form role koperasi', function () {
    $cooperativeExtras = ShieldPermissionUi::resourceExtraPermissionOptions()[ShieldPermissionUi::DOMAIN_COOPERATIVE] ?? [];
    $hiddenForCooperative = ShieldPermissionUi::hiddenPermissionKeysForAudience(RoleAudience::Cooperative);

    expect($cooperativeExtras)->toHaveKeys([
        'ViewAny:CooperativeMonitoring',
        'View:CooperativeMonitoring',
        'Submit:CooperativeMonitoringFinding',
    ])
        ->and($hiddenForCooperative)->not->toContain('Submit:CooperativeMonitoringFinding')
        ->and($hiddenForCooperative)->not->toContain('View:CooperativeMonitoring');
});

it('permission piutang anggota tampil di toko untuk role koperasi bukan tab sistem ops', function () {
    $storeExtras = ShieldPermissionUi::resourceExtraPermissionOptions()[ShieldPermissionUi::DOMAIN_STORE] ?? [];
    $ops = ShieldPermissionUi::opsCustomPermissionOptions();
    $hiddenForCooperative = ShieldPermissionUi::hiddenPermissionKeysForAudience(RoleAudience::Cooperative);
    $hiddenForPlatform = ShieldPermissionUi::hiddenPermissionKeysForAudience(RoleAudience::Platform);

    $memberCreditPermissions = [
        MemberCreditService::PERMISSION_VIEW_REPORT,
        MemberCreditService::PERMISSION_SELL,
        MemberCreditService::PERMISSION_APPROVE_OVER_LIMIT,
        MemberCreditService::PERMISSION_MANAGE_LIMIT,
        MemberCreditService::PERMISSION_RECEIVE_PAYMENT,
        MemberCreditService::PERMISSION_CANCEL_PAYMENT,
        MemberCreditService::PERMISSION_WRITE_OFF,
    ];

    expect($storeExtras)->toHaveKeys($memberCreditPermissions);

    foreach ($memberCreditPermissions as $permission) {
        expect($ops)->not->toHaveKey($permission)
            ->and($hiddenForCooperative)->not->toContain($permission)
            ->and($hiddenForPlatform)->toContain($permission);
    }
});

it('izin kerja toko tampil di toko untuk role koperasi bukan tab sistem ops', function () {
    $storeExtras = ShieldPermissionUi::resourceExtraPermissionOptions()[ShieldPermissionUi::DOMAIN_STORE] ?? [];
    $ops = ShieldPermissionUi::opsCustomPermissionOptions();
    $hiddenForCooperative = ShieldPermissionUi::hiddenPermissionKeysForAudience(RoleAudience::Cooperative);
    $hiddenForPlatform = ShieldPermissionUi::hiddenPermissionKeysForAudience(RoleAudience::Platform);

    $storePermissions = [
        'ViewStockCard:Product',
        'Refund:PosTransaction',
        'DeleteAny:PosTransaction',
        'DeleteAny:Order',
        'ForceClose:PosShift',
    ];

    expect($storeExtras)->toHaveKeys($storePermissions);

    foreach ($storePermissions as $permission) {
        expect($ops)->not->toHaveKey($permission)
            ->and($hiddenForCooperative)->not->toContain($permission)
            ->and($hiddenForPlatform)->toContain($permission);
    }
});
