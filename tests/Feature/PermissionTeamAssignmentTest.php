<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionTeam;
use App\Support\UserDirectory;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;

function permissionTeamCooperative(string $name): Cooperative
{
    return Cooperative::query()->create([
        'village_id' => null,
        'name' => $name,
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);
}

it('menyimpan katalog role dengan team_id global', function () {
    PermissionTeam::activate(5);

    $role = Role::findOrCreate('kasir-katalog', 'web');

    expect($role->team_id)->toEqual(PermissionTeam::GLOBAL_ID)
        ->and(Role::catalog()->where('name', 'kasir-katalog')->exists())->toBeTrue();
});

it('menetapkan role platform pada pivot global', function () {
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);

    $role = Role::findOrCreate('pimpinan', 'web');
    $user = User::factory()->pimpinan()->create();

    PermissionTeam::syncUserRoles($user, [$role->id]);

    $this->assertDatabaseHas(config('permission.table_names.model_has_roles'), [
        'role_id' => $role->id,
        'model_id' => $user->id,
        'model_type' => $user->getMorphClass(),
        'team_id' => PermissionTeam::GLOBAL_ID,
    ]);

    expect($user->fresh()->hasRole('pimpinan'))->toBeTrue();
});

it('menetapkan role pengelola pada pivot koperasi', function () {
    $cooperative = permissionTeamCooperative('Koperasi Assignment A');
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);

    $role = Role::findOrCreate('Ketua', 'web');
    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    PermissionTeam::syncUserRoles($user, [$role->id]);

    $this->assertDatabaseHas(config('permission.table_names.model_has_roles'), [
        'role_id' => $role->id,
        'model_id' => $user->id,
        'model_type' => $user->getMorphClass(),
        'team_id' => $cooperative->id,
    ]);
});

it('tidak membocorkan role antar koperasi', function () {
    $alpha = permissionTeamCooperative('Koperasi Alpha Role');
    $beta = permissionTeamCooperative('Koperasi Beta Role');

    $role = Role::findOrCreate('kasir', 'web');
    $kasir = User::factory()->create(['cooperative_id' => $alpha->id]);

    PermissionTeam::syncUserRoles($kasir, [$role->id]);

    PermissionTeam::activate((int) $alpha->id);
    $kasir->unsetRelation('roles');

    expect($kasir->hasRole('kasir'))->toBeTrue();

    PermissionTeam::activate((int) $beta->id);
    $kasir->unsetRelation('roles');

    expect($kasir->hasRole('kasir'))->toBeFalse();
});

it('menyetel team Spatie dari tenant Filament', function () {
    $cooperative = permissionTeamCooperative('Koperasi Tenant Team');
    $ops = User::factory()->ops()->create();

    $this->actingAs($ops);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative);
    PermissionTeam::syncFromFilament();

    expect(PermissionTeam::current())->toBe((int) $cooperative->id);

    Filament::setTenant(null);
    PermissionTeam::syncFromFilament();

    expect(PermissionTeam::current())->toBe(PermissionTeam::GLOBAL_ID);
});

it('menampilkan katalog role global di panel tenant', function () {
    PermissionTeam::activate(99);

    $kasir = Role::findOrCreate('kasir', 'web');
    $superAdmin = Role::findOrCreate((string) config('filament-shield.super_admin.name'), 'web');

    $dinas = User::factory()->dinas()->create();
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $ids = UserDirectory::constrainRoles(Role::query(), $dinas)->pluck('id');

    expect($ids)->toContain($kasir->id)
        ->and($ids)->not->toContain($superAdmin->id);
});

it('tidak membuat kolom team_id ambigu saat memuat assignedRoles', function () {
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);

    $role = Role::findOrCreate('kasir', 'web');
    $ops = User::factory()->ops()->create();
    $user = User::factory()->dinas()->create();

    PermissionTeam::syncUserRoles($user, [$role->id]);
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);

    $roles = UserDirectory::constrainRoles($user->assignedRoles()->getQuery(), $ops)->get();

    expect($roles->pluck('id'))->toContain($role->id);
});

it('menyimpan role Shield tanpa team_id sebagai katalog global', function () {
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);

    $role = Role::query()->create([
        'name' => 'Ketua Koperasi Shield',
        'guard_name' => 'web',
    ]);

    expect($role->fresh()->team_id)->toEqual(PermissionTeam::GLOBAL_ID);

    $ops = User::factory()->ops()->create();
    $ids = UserDirectory::constrainRoles(Role::query(), $ops)->pluck('name');

    expect($ids)->toContain('Ketua Koperasi Shield');
});

it('menampilkan role katalog lama dengan team_id null', function () {
    $roleId = DB::table('roles')->insertGetId([
        'name' => 'Ketua Lama Null',
        'guard_name' => 'web',
        'team_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $ops = User::factory()->ops()->create();
    $ids = UserDirectory::constrainRoles(Role::query(), $ops)->pluck('id');

    expect($ids)->toContain($roleId);
});
