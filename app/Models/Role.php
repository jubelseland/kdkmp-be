<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RoleAudience;
use App\Support\PermissionTeam;
use BackedEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Permission\Contracts\Role as RoleContract;
use Spatie\Permission\Guard;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;

use function Illuminate\Support\enum_value;

class Role extends SpatieRole
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audience' => RoleAudience::class,
        ];
    }

    /**
     * @return BelongsTo<Cooperative, $this>
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class, 'team_id');
    }

    /**
     * Batasan tampilan role pengelola: kosong = global untuk semua koperasi.
     *
     * @return BelongsToMany<Cooperative, $this>
     */
    public function cooperatives(): BelongsToMany
    {
        return $this->belongsToMany(Cooperative::class, 'cooperative_role')
            ->withTimestamps();
    }

    protected static function booted(): void
    {
        static::saving(function (Role $role): void {
            $teamKey = app(PermissionRegistrar::class)->teamsKey;

            if ($role->{$teamKey} === null || $role->{$teamKey} === '') {
                $role->{$teamKey} = PermissionTeam::GLOBAL_ID;
            }

            if ($role->audience === null) {
                $role->audience = RoleAudience::Cooperative;
            }
        });

        static::saved(function (Role $role): void {
            if ($role->wasChanged('audience') && ! $role->audience?->allowsCooperativeVisibility()) {
                $role->cooperatives()->detach();
            }
        });
    }

    /**
     * @param  Builder<Role>  $query
     * @return Builder<Role>
     */
    public function scopeGlobal(Builder $query): Builder
    {
        $column = $query->getModel()->getTable().'.team_id';

        return $query->where(function (Builder $teamQuery) use ($column): void {
            $teamQuery->where($column, PermissionTeam::GLOBAL_ID)
                ->orWhereNull($column);
        });
    }

    /**
     * @param  Builder<Role>  $query
     * @return Builder<Role>
     */
    public function scopeForAudience(Builder $query, RoleAudience $audience): Builder
    {
        return $query->where(
            $query->getModel()->getTable().'.audience',
            $audience->value,
        );
    }

    /**
     * Role cooperative yang global ATAU diizinkan untuk koperasi tertentu.
     *
     * @param  Builder<Role>  $query
     * @return Builder<Role>
     */
    public function scopeVisibleToCooperative(Builder $query, ?int $cooperativeId): Builder
    {
        return $query
            ->forAudience(RoleAudience::Cooperative)
            ->where(function (Builder $visibility) use ($cooperativeId): void {
                $visibility->whereDoesntHave('cooperatives');

                if ($cooperativeId !== null) {
                    $visibility->orWhereHas(
                        'cooperatives',
                        fn (Builder $cooperatives): Builder => $cooperatives->where(
                            (new Cooperative)->getTable().'.id',
                            $cooperativeId,
                        ),
                    );
                }
            });
    }

    /**
     * @return Builder<Role>
     */
    public static function catalog(): Builder
    {
        return static::query()->withoutGlobalScopes()->global();
    }

    /**
     * Katalog role selalu global (`team_id = 0`), bukan salinan per koperasi.
     *
     * @return RoleContract|Role
     */
    public static function findOrCreate(BackedEnum|string $name, ?string $guardName = null, ?RoleAudience $audience = null): RoleContract
    {
        $name = enum_value($name);
        $guardName ??= Guard::getDefaultName(static::class);

        $role = static::findByParam([
            'name' => $name,
            'guard_name' => $guardName,
        ]);

        if ($role) {
            if ($audience instanceof RoleAudience && $role instanceof self && $role->audience !== $audience) {
                $role->audience = $audience;
                $role->save();
            }

            return $role;
        }

        return static::query()->create([
            'name' => $name,
            'guard_name' => $guardName,
            'team_id' => PermissionTeam::GLOBAL_ID,
            'audience' => $audience ?? RoleAudience::Cooperative,
        ]);
    }

    /**
     * Role katalog (`team_id = 0` atau NULL lama) terlihat di semua konteks tenant.
     *
     * @param  array<string, mixed>  $params
     */
    protected static function findByParam(array $params = []): ?RoleContract
    {
        $query = static::query()->withoutGlobalScopes();
        $registrar = app(PermissionRegistrar::class);

        if ($registrar->teams) {
            $teamsKey = $registrar->teamsKey;
            $teamId = $params[$teamsKey] ?? getPermissionsTeamId();

            $query->where(function (Builder $query) use ($teamsKey, $teamId): void {
                $query->whereNull($teamsKey)
                    ->orWhere($teamsKey, PermissionTeam::GLOBAL_ID);

                if ($teamId !== null && $teamId !== '' && (int) $teamId !== PermissionTeam::GLOBAL_ID) {
                    $query->orWhere($teamsKey, $teamId);
                }
            });

            unset($params[$teamsKey]);
        }

        foreach ($params as $key => $value) {
            $query->where($key, $value);
        }

        return $query->first();
    }
}
