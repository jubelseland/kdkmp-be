<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles\Concerns;

use App\Enums\RoleAudience;
use App\Models\Role;
use App\Support\Shield\ShieldPermissionUi;
use BezhanSalleh\FilamentShield\Support\Utils;
use Illuminate\Support\Collection;

trait SyncsRoleCooperatives
{
    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    protected function extractCooperativeIds(array $data): array
    {
        return collect($data['cooperative_ids'] ?? [])
            ->filter(fn (mixed $id): bool => filled($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $cooperativeIds
     */
    protected function syncRoleCooperatives(Role $record, RoleAudience $audience, array $cooperativeIds): void
    {
        $record->cooperatives()->sync(
            $audience->allowsCooperativeVisibility() ? $cooperativeIds : []
        );
    }

    protected function resolveAudience(mixed $raw): RoleAudience
    {
        if ($raw instanceof RoleAudience) {
            return $raw;
        }

        return RoleAudience::tryFrom((string) ($raw ?? '')) ?? RoleAudience::Cooperative;
    }

    /**
     * @param  Collection<int, mixed>  $permissions
     * @param  list<string>  $preserveNames
     */
    protected function syncRolePermissions(
        Role $record,
        Collection $permissions,
        string $guardName,
        array $preserveNames = [],
    ): void {
        $names = $permissions
            ->filter(fn (mixed $permission): bool => is_string($permission) && $permission !== '')
            ->merge($preserveNames)
            ->unique()
            ->values();

        $permissionModels = collect();

        $names->each(function (mixed $permission) use ($permissionModels, $guardName): void {
            $permissionModels->push(Utils::getPermissionModel()::firstOrCreate([
                'name' => $permission,
                'guard_name' => $guardName,
            ]));
        });

        $record->syncPermissions($permissionModels);
    }

    /**
     * @return list<string>
     */
    protected function preservedHiddenPermissionNames(Role $record, RoleAudience $audience): array
    {
        $hidden = ShieldPermissionUi::hiddenPermissionKeysForAudience($audience);

        if ($hidden === []) {
            return [];
        }

        return $record->permissions()
            ->whereIn('name', $hidden)
            ->pluck('name')
            ->map(fn (mixed $name): string => (string) $name)
            ->all();
    }
}
