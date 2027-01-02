<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Enums\RoleAudience;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Models\Cooperative;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\MemberCreditService;
use App\Support\Shield\ShieldPermissionUi;
use App\Support\UserDirectory;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

function roleAudienceCooperative(string $name): Cooperative
{
    return Cooperative::query()->create([
        'village_id' => null,
        'name' => $name,
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
        'slug' => 'role-audience-'.uniqid(),
    ]);
}

it('menyembunyikan role platform dari dropdown admin koperasi', function () {
    $cooperative = roleAudienceCooperative('Koperasi Filter Platform');

    $kasir = Role::findOrCreate('kasir-filter', 'web', RoleAudience::Cooperative);
    $pembina = Role::findOrCreate('pembina', 'web', RoleAudience::Platform);

    $actor = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'affiliation' => Affiliation::Cooperative,
        'status' => User::STATUS_APPROVED,
    ]);

    $this->actingAs($actor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative);

    $ids = UserDirectory::constrainRoles(Role::query(), $actor)
        ->pluck('id');

    expect($ids)->toContain($kasir->id)
        ->and($ids)->not->toContain($pembina->id);
});

it('hanya menampilkan role khusus koperasi pada tenant terkait', function () {
    $alpha = roleAudienceCooperative('Koperasi Alpha Visibility');
    $beta = roleAudienceCooperative('Koperasi Beta Visibility');

    $globalKasir = Role::findOrCreate('kasir-global', 'web', RoleAudience::Cooperative);
    $alphaOnly = Role::findOrCreate('kasir-alpha-only', 'web', RoleAudience::Cooperative);
    $alphaOnly->cooperatives()->sync([$alpha->id]);

    $actor = User::factory()->create([
        'cooperative_id' => $beta->id,
        'affiliation' => Affiliation::Cooperative,
        'status' => User::STATUS_APPROVED,
    ]);

    $this->actingAs($actor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($beta);

    $ids = UserDirectory::constrainRoles(Role::query(), $actor, Affiliation::Cooperative, (int) $beta->id)
        ->pluck('id');

    expect($ids)->toContain($globalKasir->id)
        ->and($ids)->not->toContain($alphaOnly->id);

    $alphaIds = UserDirectory::constrainRoles(Role::query(), $actor, Affiliation::Cooperative, (int) $alpha->id)
        ->pluck('id');

    expect($alphaIds)->toContain($globalKasir->id)
        ->and($alphaIds)->toContain($alphaOnly->id);
});

it('ops melihat role platform saat affiliation pimpinan', function () {
    $ops = User::factory()->ops()->approved()->create();
    $pimpinanRole = Role::findOrCreate('pimpinan', 'web', RoleAudience::Platform);
    $kasir = Role::findOrCreate('kasir-ops-filter', 'web', RoleAudience::Cooperative);

    $this->actingAs($ops);
    Filament::setCurrentPanel(Filament::getPanel('ops'));

    $ids = UserDirectory::constrainRoles(Role::query(), $ops, Affiliation::Pimpinan)
        ->pluck('id');

    expect($ids)->toContain($pimpinanRole->id)
        ->and($ids)->not->toContain($kasir->id);
});

it('menolak sync role platform ke user koperasi', function () {
    $cooperative = roleAudienceCooperative('Koperasi Sync Guard');
    $pembina = Role::findOrCreate('pembina', 'web', RoleAudience::Platform);
    $kasir = Role::findOrCreate('kasir-sync-guard', 'web', RoleAudience::Cooperative);

    $actor = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'affiliation' => Affiliation::Cooperative,
        'status' => User::STATUS_APPROVED,
    ]);

    $this->actingAs($actor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative);

    $allowed = UserDirectory::syncableRoleIds(
        $actor,
        [$pembina->id, $kasir->id],
        Affiliation::Cooperative,
        (int) $cooperative->id,
    );

    expect($allowed)->toBe([$kasir->id]);
});

it('membersihkan pivot koperasi saat audience diganti ke platform', function () {
    $cooperative = roleAudienceCooperative('Koperasi Detach Pivot');
    $role = Role::findOrCreate('kasir-detach', 'web', RoleAudience::Cooperative);
    $role->cooperatives()->sync([$cooperative->id]);

    expect($role->cooperatives()->count())->toBe(1);

    $role->audience = RoleAudience::Platform;
    $role->save();

    expect($role->fresh()->cooperatives()->count())->toBe(0);
});

it('menyimpan batasan koperasi dari form edit role ops', function () {
    $cooperative = roleAudienceCooperative('Koperasi Form Sync');
    $role = Role::findOrCreate('kasir-form-sync', 'web', RoleAudience::Cooperative);

    $ops = User::factory()->ops()->approved()->create();
    $this->actingAs($ops);
    Filament::setCurrentPanel(Filament::getPanel('ops'));

    Livewire::test(EditRole::class, [
        'record' => $role->getKey(),
    ])
        ->fillForm([
            'name' => $role->name,
            'guard_name' => 'web',
            'audience' => RoleAudience::Cooperative->value,
            'cooperative_ids' => [$cooperative->id],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($role->fresh()->cooperatives()->pluck('cooperatives.id')->all())
        ->toBe([(int) $cooperative->id]);
});

it('memberi izin piutang anggota ke role koperasi dari form edit role ops', function () {
    $role = Role::findOrCreate('bendahara-piutang', 'web', RoleAudience::Cooperative);

    $ops = User::factory()->ops()->approved()->create();
    $this->actingAs($ops);
    Filament::setCurrentPanel(Filament::getPanel('ops'));

    Livewire::test(EditRole::class, [
        'record' => $role->getKey(),
    ])
        ->assertFormFieldVisible('resource_extra_'.ShieldPermissionUi::DOMAIN_STORE)
        ->fillForm([
            'name' => $role->name,
            'guard_name' => 'web',
            'audience' => RoleAudience::Cooperative->value,
            'resource_extra_'.ShieldPermissionUi::DOMAIN_STORE => [
                MemberCreditService::PERMISSION_VIEW_REPORT,
                MemberCreditService::PERMISSION_RECEIVE_PAYMENT,
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $permissionNames = $role->fresh()->permissions->pluck('name');

    expect($permissionNames)->toContain(MemberCreditService::PERMISSION_VIEW_REPORT)
        ->and($permissionNames)->toContain(MemberCreditService::PERMISSION_RECEIVE_PAYMENT)
        ->and($permissionNames)->not->toContain(MemberCreditService::PERMISSION_WRITE_OFF);
});

it('menyimpan izin konsinyasi dari kotaknya sendiri tanpa menghapus izin piutang', function () {
    $role = Role::findOrCreate('bendahara-konsinyasi', 'web', RoleAudience::Cooperative);
    $role->givePermissionTo(Permission::findOrCreate(MemberCreditService::PERMISSION_VIEW_REPORT, 'web'));
    $role->givePermissionTo(Permission::findOrCreate(ConsignmentAccess::PERMISSION_VIEW_REPORT, 'web'));

    $this->actingAs(User::factory()->ops()->approved()->create());
    Filament::setCurrentPanel(Filament::getPanel('ops'));

    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->assertFormSet(['resource_extra_consignment' => [ConsignmentAccess::PERMISSION_VIEW_REPORT]])
        ->fillForm(['resource_extra_consignment' => [ConsignmentAccess::PERMISSION_SETTLE]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($role->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe([
        ConsignmentAccess::PERMISSION_SETTLE,
        MemberCreditService::PERMISSION_VIEW_REPORT,
    ]);
});

it('menampilkan kotak pencarian modul pada form edit role ops', function () {
    $role = Role::findOrCreate('kasir-pencarian', 'web', RoleAudience::Cooperative);

    $ops = User::factory()->ops()->approved()->create();
    $this->actingAs($ops);
    Filament::setCurrentPanel(Filament::getPanel('ops'));

    Livewire::test(EditRole::class, [
        'record' => $role->getKey(),
    ])->assertSee('Cari modul atau izin');
});

it('mempertahankan dan bisa mencabut izin kerja toko lewat form edit role ops', function () {
    $role = Role::findOrCreate('kasir-izin-toko', 'web', RoleAudience::Cooperative);

    foreach (['ViewStockCard:Product', 'Refund:PosTransaction'] as $name) {
        $role->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
    }

    $ops = User::factory()->ops()->approved()->create();
    $this->actingAs($ops);
    Filament::setCurrentPanel(Filament::getPanel('ops'));

    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($role->fresh()->permissions->pluck('name')->all())
        ->toContain('ViewStockCard:Product', 'Refund:PosTransaction');

    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->fillForm(['resource_extra_'.ShieldPermissionUi::DOMAIN_STORE => ['Refund:PosTransaction']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($role->fresh()->permissions->pluck('name')->all())
        ->toContain('Refund:PosTransaction')
        ->not->toContain('ViewStockCard:Product');
});
