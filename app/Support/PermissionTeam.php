<?php

namespace App\Support;

use App\Models\Cooperative;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\PermissionRegistrar;

final class PermissionTeam
{
    public const GLOBAL_ID = 0;

    public static function globalId(): int
    {
        return self::GLOBAL_ID;
    }

    public static function forUser(User $user): int
    {
        return $user->cooperative_id !== null
            ? (int) $user->cooperative_id
            : self::GLOBAL_ID;
    }

    public static function current(): int
    {
        $teamId = getPermissionsTeamId();

        if ($teamId === null || $teamId === '') {
            return self::GLOBAL_ID;
        }

        return (int) $teamId;
    }

    public static function activate(?int $teamId): void
    {
        $next = $teamId ?? self::GLOBAL_ID;
        $previous = getPermissionsTeamId();

        setPermissionsTeamId($next);

        if ((string) $previous !== (string) $next) {
            self::flushAuthPermissionState();
        }
    }

    public static function syncFromFilament(): void
    {
        $tenant = Filament::getTenant();

        if ($tenant instanceof Cooperative) {
            setPermissionsTeamId((int) $tenant->getKey());
        } else {
            setPermissionsTeamId(self::GLOBAL_ID);
        }

        // Panel middleware bisa menghangatkan roles kosong di team 0 sebelum tenant aktif.
        self::flushAuthPermissionState();
    }

    /**
     * @param  array<int|string>  $roleIds
     */
    public static function syncUserRoles(User $user, array $roleIds): void
    {
        $ids = collect($roleIds)
            ->filter()
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $user->assignedRoles()->syncWithPivotValues($ids, [
            config('permission.column_names.team_foreign_key') => self::forUser($user),
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user->unsetRelation('roles');
        $user->unsetRelation('permissions');
        $user->unsetRelation('assignedRoles');
    }

    private static function flushAuthPermissionState(): void
    {
        $user = auth()->user();

        if ($user instanceof Model) {
            $user->unsetRelation('roles')
                ->unsetRelation('permissions');

            if ($user instanceof User) {
                $user->unsetRelation('assignedRoles');
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
