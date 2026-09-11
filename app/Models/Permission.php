<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\PermissionRegistrar;

class Permission extends SpatiePermission
{
    /**
     * Katalog role (team_id = 0) tidak boleh kena scope Filament tenancy
     * saat Spatie membangun cache permission → role.
     */
    public function roles(): BelongsToMany
    {
        $registrar = app(PermissionRegistrar::class);

        return $this->belongsToMany(
            config('permission.models.role'),
            config('permission.table_names.role_has_permissions'),
            $registrar->pivotPermission,
            $registrar->pivotRole
        )->withoutGlobalScopes();
    }

    public function cooperative()
    {
        return $this->belongsTo(Cooperative::class, 'team_id');
    }

    public function scopeGlobal($query)
    {
        $column = $query->getModel()->getTable().'.team_id';

        return $query->where(function ($teamQuery) use ($column): void {
            $teamQuery->where($column, 0)->orWhereNull($column);
        });
    }
}
