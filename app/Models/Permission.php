<?php

declare(strict_types=1);

namespace App\Models;

use Spatie\Permission\Models\Permission as SpatiePermission;

class Permission extends SpatiePermission
{
    // Relationship untuk multi-tenancy
    public function cooperative()
    {
        return $this->belongsTo(Cooperative::class, 'team_id');
    }

    // Scope untuk global permissions
    public function scopeGlobal($query)
    {
        return $query->where('team_id', 0);
    }
}
