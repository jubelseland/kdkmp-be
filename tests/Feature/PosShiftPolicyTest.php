<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Permission;
use App\Models\PosShift;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Policies\PosShiftPolicy;
use App\Support\PermissionTeam;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Izin Shift',
        'slug' => 'koperasi-izin-shift',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Izin',
        'slug' => 'toko-izin',
        'is_official' => true,
        'is_active' => true,
    ]);

    $attributes = ['cooperative_id' => $this->cooperative->id, 'store_id' => $store->id];
    $this->openShift = PosShift::factory()->create($attributes);
    $this->closedShift = PosShift::factory()->closed()->create($attributes);
});

/** Pengguna koperasi dengan izin yang diberikan lewat role. */
function shiftUserWith(array $permissions, int $cooperativeId): User
{
    $user = User::factory()->create(['cooperative_id' => $cooperativeId]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    $role = Role::findOrCreate('peran-shift-'.$user->id, 'web');

    foreach ($permissions as $name) {
        $role->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
    }

    PermissionTeam::syncUserRoles($user, [$role->id]);
    PermissionTeam::activate($cooperativeId);
    $user->unsetRelation('roles');

    return $user;
}

it('hanya mengizinkan tutup paksa bagi pemegang izin dan untuk shift terbuka', function () {
    $policy = new PosShiftPolicy;
    $manager = shiftUserWith([PosShiftPolicy::FORCE_CLOSE_PERMISSION], $this->cooperative->id);
    $viewer = shiftUserWith(['ViewAny:PosShift', 'View:PosShift'], $this->cooperative->id);

    expect($policy->forceClose($manager, $this->openShift))->toBeTrue()
        ->and($policy->forceClose($manager, $this->closedShift))->toBeFalse()
        ->and($policy->forceClose($viewer, $this->openShift))->toBeFalse()
        ->and($policy->viewAny($viewer))->toBeTrue()
        ->and($policy->viewAny($manager))->toBeFalse();
});
