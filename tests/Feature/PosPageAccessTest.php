<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\Pos as PosPage;
use App\Livewire\Pos;
use App\Models\Cooperative;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionTeam;
use Filament\Facades\Filament;
use Livewire\Livewire;

function posAccessCooperative(string $name): Cooperative
{
    return Cooperative::query()->create([
        'village_id' => null,
        'name' => $name,
        'slug' => str($name)->slug().'-'.uniqid(),
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);
}

function grantPosPermission(User $user, Cooperative $cooperative): void
{
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);

    Permission::firstOrCreate([
        'name' => PosPage::SHIELD_PERMISSION,
        'guard_name' => 'web',
    ]);

    $role = Role::findOrCreate('kasir-pos-test', 'web');
    $role->givePermissionTo(PosPage::SHIELD_PERMISSION);

    PermissionTeam::syncUserRoles($user, [$role->id]);
    PermissionTeam::activate((int) $cooperative->id);
    $user->unsetRelation('roles');
}

it('menolak akses display kasir tanpa permission View:Pos', function () {
    $cooperative = posAccessCooperative('Koperasi Tanpa Kasir');
    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    PermissionTeam::activate((int) $cooperative->id);
    $this->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect(PosPage::canAccess())->toBeFalse();

    Livewire::test(Pos::class)->assertForbidden();
});

it('mengizinkan akses display kasir dengan permission View:Pos', function () {
    $cooperative = posAccessCooperative('Koperasi Dengan Kasir');
    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);
    grantPosPermission($user, $cooperative);

    $this->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect(PosPage::canAccess())->toBeTrue();

    Livewire::test(Pos::class)->assertSuccessful();
});

it('menolak ops dari display kasir meski punya permission', function () {
    $cooperative = posAccessCooperative('Koperasi Ops Kasir');
    $ops = User::factory()->ops()->create();

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Permission::firstOrCreate([
        'name' => PosPage::SHIELD_PERMISSION,
        'guard_name' => 'web',
    ]);
    $role = Role::findOrCreate('ops-pos-test', 'web');
    $role->givePermissionTo(PosPage::SHIELD_PERMISSION);
    PermissionTeam::syncUserRoles($ops, [$role->id]);

    $this->actingAs($ops);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect(PosPage::canAccess())->toBeFalse();
});
