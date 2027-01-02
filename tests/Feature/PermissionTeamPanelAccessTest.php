<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Enums\RoleAudience;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\Cooperative;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Role;
use App\Models\User;
use App\Models\Village;
use App\Support\PermissionTeam;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

it('pengelola koperasi dengan role lengkap dapat membuka panel admin tenant', function () {
    $cooperative = Cooperative::query()->create([
        'village_id' => null,
        'name' => 'Koperasi Akses Panel',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
        'slug' => 'koperasi-akses-panel-'.uniqid(),
    ]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);

    $role = Role::findOrCreate('ketua-akses-panel', 'web');

    foreach (['ViewAny:Member', 'View:Member', 'ViewAny:User', 'View:Dashboard'] as $permissionName) {
        $permission = Permission::findOrCreate($permissionName, 'web');
        $role->givePermissionTo($permission);
    }

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'status' => User::STATUS_APPROVED,
    ]);

    PermissionTeam::syncUserRoles($user, [$role->id]);

    $this->actingAs($user);

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative);
    PermissionTeam::syncFromFilament();

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeTrue()
        ->and($user->can('ViewAny:Member'))->toBeTrue()
        ->and($user->can('ViewAny:User'))->toBeTrue();

    $this->get(Dashboard::getUrl(panel: 'admin', tenant: $cooperative))
        ->assertSuccessful();

    $this->get(MemberResource::getUrl('index', panel: 'admin', tenant: $cooperative))
        ->assertSuccessful();

    $this->get(UserResource::getUrl('index', panel: 'admin', tenant: $cooperative))
        ->assertSuccessful();
});

it('pengelola koperasi ditolak di portal ops meski punya ViewAny:Role', function () {
    $cooperative = Cooperative::query()->create([
        'village_id' => null,
        'name' => 'Koperasi Tolak Ops',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
        'slug' => 'koperasi-tolak-ops-'.uniqid(),
    ]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);

    $role = Role::findOrCreate('ketua-tolak-ops', 'web');
    $role->givePermissionTo(Permission::findOrCreate('ViewAny:Role', 'web'));

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'status' => User::STATUS_APPROVED,
    ]);

    PermissionTeam::syncUserRoles($user, [$role->id]);

    $this->actingAs($user);

    expect($user->canAccessPanel(Filament::getPanel('ops')))->toBeFalse();

    $this->get(RoleResource::getUrl('index', panel: 'ops'))
        ->assertForbidden();
});

it('members dapat diakses murni lewat request HTTP tanpa priming tenant manual', function () {
    // Regresi: SetPermissionTeam sebelumnya didaftarkan di middleware() umum DAN
    // tenantMiddleware() dengan class yang sama. Laravel men-dedupe middleware identik pada
    // satu route, sehingga middleware hanya jalan sekali di posisi awal (sebelum
    // Filament\Http\Middleware\IdentifyTenant menetapkan tenant). Akibatnya konteks tim Spatie
    // Permission selalu global (0), bukan tim koperasi—walau role sudah benar di-assign.
    // Test ini SENGAJA tidak memanggil Filament::setTenant()/setCurrentPanel() manual sebelum
    // request, supaya middleware pipeline asli (termasuk IdentifyTenant) benar-benar dieksekusi.
    $cooperative = Cooperative::query()->create([
        'village_id' => null,
        'name' => 'Koperasi Murni HTTP',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
        'slug' => 'koperasi-murni-http-'.uniqid(),
    ]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);

    $role = Role::findOrCreate('ketua-murni-http', 'web');
    $role->givePermissionTo(Permission::findOrCreate('ViewAny:Member', 'web'));
    $role->givePermissionTo(Permission::findOrCreate('ViewAny:User', 'web'));

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'status' => User::STATUS_APPROVED,
    ]);

    PermissionTeam::syncUserRoles($user, [$role->id]);

    $this->actingAs($user)
        ->get(MemberResource::getUrl('index', panel: 'admin', tenant: $cooperative))
        ->assertSuccessful();

    $this->actingAs($user)
        ->get(UserResource::getUrl('index', panel: 'admin', tenant: $cooperative))
        ->assertSuccessful();
});

it('members tetap boleh diakses setelah roles kosong ter-cache di team global', function () {
    $cooperative = Cooperative::query()->create([
        'village_id' => null,
        'name' => 'Koperasi Cache Team',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
        'slug' => 'koperasi-cache-team-'.uniqid(),
    ]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);

    $role = Role::findOrCreate('ketua-cache-team', 'web');
    $role->givePermissionTo(Permission::findOrCreate('ViewAny:Member', 'web'));

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'status' => User::STATUS_APPROVED,
    ]);

    PermissionTeam::syncUserRoles($user, [$role->id]);

    $this->actingAs($user);

    // Simulasi panel middleware: team global dulu, roles kosong ikut ter-load.
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    expect($user->can('ViewAny:Member'))->toBeFalse()
        ->and($user->relationLoaded('roles'))->toBeTrue();

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative);
    PermissionTeam::syncFromFilament();

    expect($user->can('ViewAny:Member'))->toBeTrue();

    $this->get(MemberResource::getUrl('index', panel: 'admin', tenant: $cooperative))
        ->assertSuccessful();
});

it('peran ikut pindah saat ops mengubah koperasi atau jenis akun pengguna', function (string $from, string $to) {
    $village = Village::create([
        'code' => '3603012001',
        'name' => 'Desa Tujuan',
        'district_id' => District::create([
            'code' => '360301',
            'name' => 'Kecamatan Tujuan',
            'regency_id' => Regency::create([
                'code' => '3603',
                'name' => 'Kabupaten Tujuan',
                'province_id' => Province::create(['code' => '36', 'name' => 'Provinsi Tujuan'])->id,
            ])->id,
        ])->id,
    ]);
    $cooperatives = collect(['kdkmp' => CooperativeType::KDKMP, 'eksisting' => CooperativeType::Umum])
        ->map(fn (CooperativeType $type, string $name): Cooperative => Cooperative::query()->create([
            'village_id' => $village->id,
            'name' => "Koperasi {$name}",
            'type' => $type,
            'status' => 'active',
            'slug' => "koperasi-{$name}-".uniqid(),
        ]));

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    $cooperativeRole = Role::findOrCreate('pengurus-pindah', 'web', RoleAudience::Cooperative);
    $dinasRole = Role::findOrCreate('dinas-pindah', 'web', RoleAudience::Platform);
    $user = User::factory()->create([
        'affiliation' => $from === 'dinas' ? Affiliation::Dinas : Affiliation::Cooperative,
        'cooperative_id' => $cooperatives->get($from)?->id,
        'status' => User::STATUS_APPROVED,
    ]);
    PermissionTeam::syncUserRoles($user, [$from === 'dinas' ? $dinasRole->id : $cooperativeRole->id]);

    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('ops'));

    $page = Livewire::test(EditUser::class, ['record' => $user->getRouteKey()]);

    if ($to === 'dinas') {
        $page->set('data.affiliation', Affiliation::Dinas->value)
            ->set('data.roles', [$dinasRole->id]);
    } else {
        $page->set('data.affiliation', Affiliation::Cooperative->value)
            ->set('data.village_id', $village->id)
            ->set('data.cooperative_id', $cooperatives[$to]->id);
    }

    if ($from === 'dinas') {
        $page->set('data.roles', [$cooperativeRole->id]);
    }

    $page->call('save')->assertHasNoFormErrors();

    $user = $user->fresh();
    $targetTeamId = $cooperatives->get($to)?->id ?? PermissionTeam::GLOBAL_ID;

    expect($user->cooperative_id)->toBe($cooperatives->get($to)?->id)
        ->and($user->assignedRoles->pluck('pivot.team_id')->all())->toBe([$targetTeamId]);
})->with([
    'kdkmp ke eksisting' => ['kdkmp', 'eksisting'],
    'eksisting ke kdkmp' => ['eksisting', 'kdkmp'],
    'koperasi ke dinas' => ['kdkmp', 'dinas'],
    'dinas ke koperasi' => ['dinas', 'eksisting'],
]);
