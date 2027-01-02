<?php

namespace App\Support;

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Enums\RoleAudience;
use App\Models\Cooperative;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class UserDirectory
{
    public static function panelId(): ?string
    {
        return Filament::getCurrentPanel()?->getId();
    }

    public static function canOpen(User $actor): bool
    {
        if ($actor->isPimpinan()) {
            return false;
        }

        return match (self::panelId()) {
            'ops' => $actor->isOps(),
            'superadmin', 'superadmin-umum' => $actor->canAccessDinasWorkspace(),
            'admin', 'koperasi' => $actor->isOps()
                || ($actor->isCooperativeUser() && self::hasPermission($actor, 'ViewAny:User')),
            default => false,
        };
    }

    public static function canCreate(User $actor): bool
    {
        if ($actor->isPimpinan()) {
            return false;
        }

        return match (self::panelId()) {
            'ops' => $actor->isOps(),
            'superadmin', 'superadmin-umum' => $actor->canAccessDinasWorkspace(),
            'admin', 'koperasi' => $actor->isOps()
                || ($actor->isCooperativeUser() && self::hasPermission($actor, 'Create:User')),
            default => false,
        };
    }

    public static function canMutate(User $actor): bool
    {
        if ($actor->isPimpinan()) {
            return false;
        }

        return match (self::panelId()) {
            'ops' => $actor->isOps(),
            'superadmin', 'superadmin-umum' => $actor->canAccessDinasWorkspace(),
            'admin', 'koperasi' => $actor->isOps()
                || ($actor->isCooperativeUser() && self::hasPermission($actor, 'Update:User')),
            default => false,
        };
    }

    public static function canManage(User $actor, User $target): bool
    {
        if (! self::canOpen($actor)) {
            return false;
        }

        return self::constrain(User::query(), $actor)->whereKey($target->getKey())->exists();
    }

    public static function canChangeAffiliation(User $actor): bool
    {
        return $actor->isOps() && self::panelId() === 'ops';
    }

    public static function showsOriginStep(): bool
    {
        return in_array(self::panelId(), ['ops', 'superadmin', 'superadmin-umum'], true);
    }

    public static function defaultAffiliation(): Affiliation
    {
        return self::panelId() === 'ops'
            ? Affiliation::Ops
            : Affiliation::Cooperative;
    }

    public static function cooperativeTypeForPanel(): ?CooperativeType
    {
        return match (self::panelId()) {
            'superadmin', 'admin' => CooperativeType::KDKMP,
            'superadmin-umum', 'koperasi' => CooperativeType::Umum,
            default => null,
        };
    }

    /**
     * Tipe koperasi yang dikelola lewat menu Data Koperasi di panel aktif. Menu itu hanya ada di panel ops
     * bila brand tidak memakai panel dinas, dan isinya koperasi umum.
     */
    public static function managedCooperativeType(): ?CooperativeType
    {
        if (self::panelId() === 'ops' && Brand::hasPlatformMenuInOps()) {
            return CooperativeType::Umum;
        }

        return self::cooperativeTypeForPanel();
    }

    public static function tenantCooperativeId(User $actor): ?int
    {
        $tenant = Filament::getTenant();

        if ($tenant instanceof Cooperative) {
            return (int) $tenant->getKey();
        }

        return $actor->cooperative_id !== null ? (int) $actor->cooperative_id : null;
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public static function constrain(Builder $query, User $actor): Builder
    {
        return match (self::panelId()) {
            'ops' => $query,
            'superadmin' => $query
                ->where('affiliation', Affiliation::Cooperative)
                ->whereHas(
                    'cooperative',
                    fn (Builder $cooperativeQuery): Builder => $cooperativeQuery->where('type', CooperativeType::KDKMP),
                ),
            'superadmin-umum' => $query
                ->where('affiliation', Affiliation::Cooperative)
                ->whereHas(
                    'cooperative',
                    fn (Builder $cooperativeQuery): Builder => $cooperativeQuery->where('type', CooperativeType::Umum),
                ),
            'admin', 'koperasi' => $query
                ->where('affiliation', Affiliation::Cooperative)
                ->where('cooperative_id', self::tenantCooperativeId($actor)),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * @param  Builder<Role>  $query
     * @return Builder<Role>
     */
    public static function constrainRoles(
        Builder $query,
        User $actor,
        ?Affiliation $forAffiliation = null,
        ?int $forCooperativeId = null,
    ): Builder {
        $roleTable = (new Role)->getTable();

        $query->withoutGlobalScopes()
            ->where(function (Builder $teamQuery) use ($roleTable): void {
                $teamQuery->where("{$roleTable}.team_id", PermissionTeam::GLOBAL_ID)
                    ->orWhereNull("{$roleTable}.team_id");
            })
            ->where("{$roleTable}.guard_name", 'web')
            ->orderBy("{$roleTable}.name");

        if (! $actor->isOps()) {
            $query->where("{$roleTable}.name", '!=', self::superAdminRoleName());
        }

        $affiliation = $forAffiliation ?? self::defaultRoleAffiliationForActor($actor);
        $cooperativeId = $forCooperativeId ?? self::tenantCooperativeId($actor);

        if ($affiliation === null) {
            return $query;
        }

        return match ($affiliation) {
            Affiliation::Cooperative => $query->visibleToCooperative($cooperativeId),
            Affiliation::Dinas, Affiliation::Pimpinan => $query->forAudience(RoleAudience::Platform),
            Affiliation::Ops => $query->forAudience(RoleAudience::Ops),
        };
    }

    /**
     * @param  array<int|string>  $roleIds
     * @return array<int>
     */
    public static function syncableRoleIds(
        User $actor,
        array $roleIds,
        ?Affiliation $forAffiliation = null,
        ?int $forCooperativeId = null,
    ): array {
        $ids = collect($roleIds)
            ->filter()
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return [];
        }

        return self::constrainRoles(
            Role::query()->whereIn('id', $ids),
            $actor,
            $forAffiliation,
            $forCooperativeId,
        )
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    private static function defaultRoleAffiliationForActor(User $actor): ?Affiliation
    {
        return match (self::panelId()) {
            // Ops tanpa konteks form: tampilkan semua (filter audience datang dari form affiliation).
            'ops' => null,
            'superadmin', 'superadmin-umum', 'admin', 'koperasi' => Affiliation::Cooperative,
            default => Affiliation::Cooperative,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(User $actor, array $data, ?User $existing = null): array
    {
        if ($existing instanceof User && ! self::canManage($actor, $existing)) {
            abort(403);
        }

        if ($existing === null && ! self::canCreate($actor)) {
            abort(403);
        }

        $affiliation = self::resolvedAffiliation($actor, $data, $existing);
        $data['affiliation'] = $affiliation;

        if ($affiliation === Affiliation::Cooperative) {
            $data['cooperative_id'] = self::resolvedCooperativeId($actor, $data, $existing);
        } else {
            $data['cooperative_id'] = null;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function resolvedAffiliation(User $actor, array $data, ?User $existing): Affiliation
    {
        if (! self::canChangeAffiliation($actor)) {
            return $existing?->affiliation ?? Affiliation::Cooperative;
        }

        $raw = $data['affiliation'] ?? Affiliation::Ops->value;

        if ($raw instanceof Affiliation) {
            return $raw;
        }

        return Affiliation::from((string) $raw);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function resolvedCooperativeId(User $actor, array $data, ?User $existing): int
    {
        if (in_array(self::panelId(), ['admin', 'koperasi'], true)) {
            $tenantId = self::tenantCooperativeId($actor);

            if ($tenantId === null) {
                throw ValidationException::withMessages([
                    'cooperative_id' => 'Koperasi aktif tidak ditemukan.',
                ]);
            }

            return $tenantId;
        }

        $cooperativeId = $data['cooperative_id'] ?? $existing?->cooperative_id;

        if (blank($cooperativeId)) {
            throw ValidationException::withMessages([
                'cooperative_id' => 'Koperasi wajib dipilih untuk akun pengelola koperasi.',
            ]);
        }

        $query = Cooperative::query()->whereKey($cooperativeId);
        $type = self::cooperativeTypeForPanel();

        if ($type instanceof CooperativeType) {
            $query->where('type', $type);
        }

        if (! $query->exists()) {
            throw ValidationException::withMessages([
                'cooperative_id' => 'Koperasi tidak valid untuk portal ini.',
            ]);
        }

        return (int) $cooperativeId;
    }

    private static function hasPermission(User $actor, string $permission): bool
    {
        return SafePermission::userCanAny($actor, [$permission]);
    }

    private static function superAdminRoleName(): string
    {
        return (string) config('filament-shield.super_admin.name', 'super_admin');
    }
}
