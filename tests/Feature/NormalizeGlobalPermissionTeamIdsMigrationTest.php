<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use App\Support\PermissionTeam;
use Illuminate\Support\Facades\DB;

function runNormalizeGlobalPermissionTeamIdsMigration(): void
{
    $migration = require base_path('database/migrations/2026_09_10_234359_normalize_global_permission_team_ids.php');
    $migration->up();
}

function makeNormalizeTestRole(string $name, ?int $teamId): int
{
    return DB::table('roles')->insertGetId([
        'name' => $name,
        'guard_name' => 'web',
        'team_id' => $teamId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function assignNormalizeTestRole(int $roleId, User $user, int $teamId): void
{
    DB::table('model_has_roles')->insert([
        'role_id' => $roleId,
        'model_type' => $user->getMorphClass(),
        'model_id' => $user->id,
        'team_id' => $teamId,
    ]);
}

function makeNormalizeTestCooperativeUser(): User
{
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Normalize '.uniqid(),
        'slug' => 'koperasi-normalize-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    return User::factory()->create(['cooperative_id' => $cooperative->id]);
}

it('memindahkan role global user koperasi ke team koperasinya', function (): void {
    $user = makeNormalizeTestCooperativeUser();
    $roleId = makeNormalizeTestRole('normalize-move-'.uniqid(), PermissionTeam::GLOBAL_ID);

    assignNormalizeTestRole($roleId, $user, PermissionTeam::GLOBAL_ID);

    runNormalizeGlobalPermissionTeamIdsMigration();

    expect(DB::table('model_has_roles')
        ->where('model_id', $user->id)
        ->where('role_id', $roleId)
        ->pluck('team_id')
        ->all())->toBe([$user->cooperative_id]);
});

it('tidak gagal saat user koperasi sudah punya role yang sama di team koperasinya', function (): void {
    $user = makeNormalizeTestCooperativeUser();
    $roleId = makeNormalizeTestRole('normalize-duplicate-'.uniqid(), PermissionTeam::GLOBAL_ID);

    assignNormalizeTestRole($roleId, $user, PermissionTeam::GLOBAL_ID);
    assignNormalizeTestRole($roleId, $user, $user->cooperative_id);

    runNormalizeGlobalPermissionTeamIdsMigration();

    expect(DB::table('model_has_roles')
        ->where('model_id', $user->id)
        ->where('role_id', $roleId)
        ->pluck('team_id')
        ->all())->toBe([$user->cooperative_id]);
});

it('menggabungkan role tanpa team ke role global tanpa bentrok assignment', function (): void {
    $user = User::factory()->create(['cooperative_id' => null]);
    $name = 'normalize-merge-'.uniqid();
    $globalRoleId = makeNormalizeTestRole($name, PermissionTeam::GLOBAL_ID);
    $legacyRoleId = makeNormalizeTestRole($name, null);

    assignNormalizeTestRole($globalRoleId, $user, PermissionTeam::GLOBAL_ID);
    assignNormalizeTestRole($legacyRoleId, $user, PermissionTeam::GLOBAL_ID);

    runNormalizeGlobalPermissionTeamIdsMigration();

    expect(DB::table('roles')->where('id', $legacyRoleId)->exists())->toBeFalse()
        ->and(DB::table('model_has_roles')
            ->where('model_id', $user->id)
            ->whereIn('role_id', [$globalRoleId, $legacyRoleId])
            ->pluck('role_id')
            ->all())->toBe([$globalRoleId]);
});

it('aman dijalankan ulang setelah sebagian langkah sudah diterapkan', function (): void {
    $user = makeNormalizeTestCooperativeUser();
    $roleId = makeNormalizeTestRole('normalize-rerun-'.uniqid(), PermissionTeam::GLOBAL_ID);

    assignNormalizeTestRole($roleId, $user, PermissionTeam::GLOBAL_ID);

    runNormalizeGlobalPermissionTeamIdsMigration();
    runNormalizeGlobalPermissionTeamIdsMigration();

    expect(DB::table('model_has_roles')
        ->where('model_id', $user->id)
        ->where('role_id', $roleId)
        ->count())->toBe(1);
});
