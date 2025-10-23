<?php

declare(strict_types=1);

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    // Relationship untuk multi-tenancy
    public function cooperative()
    {
        return $this->belongsTo(Cooperative::class, 'team_id');
    }

    // Scope untuk global roles
    public function scopeGlobal($query)
    {
        return $query->where('team_id', 0);
    }
}
