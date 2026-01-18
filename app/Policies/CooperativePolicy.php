<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\Cooperative;
use Illuminate\Auth\Access\HandlesAuthorization;

class CooperativePolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        // Allow all authenticated users to view cooperatives list
        // Filtering will be done in the resource query
        return true;
    }

    public function view(AuthUser $authUser, Cooperative $cooperative): bool
    {
        // Superadmin (cooperative_id = null) atau user dengan role super_admin bisa melihat semua koperasi
        $isSuperAdmin = method_exists($authUser, 'isSuperAdmin') && $authUser->isSuperAdmin();
        $hasSuperAdminRole = method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin');

        if ($isSuperAdmin || $hasSuperAdminRole) {
            return true;
        }

        // Admin koperasi hanya bisa melihat koperasinya sendiri
        return $authUser->cooperative_id === $cooperative->id;
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Cooperative');
    }

    public function update(AuthUser $authUser, Cooperative $cooperative): bool
    {
        // No permission check needed - rely on cooperative_id match

        // Superadmin (cooperative_id = null) atau user dengan role super_admin bisa update semua koperasi
        $isSuperAdmin = method_exists($authUser, 'isSuperAdmin') && $authUser->isSuperAdmin();
        $hasSuperAdminRole = method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin');

        if ($isSuperAdmin || $hasSuperAdminRole) {
            return true;
        }

        // Admin koperasi hanya bisa update koperasinya sendiri
        return $authUser->cooperative_id === $cooperative->id;
    }

    public function delete(AuthUser $authUser, Cooperative $cooperative): bool
    {
        return $authUser->can('Delete:Cooperative');
    }

    public function restore(AuthUser $authUser, Cooperative $cooperative): bool
    {
        return $authUser->can('Restore:Cooperative');
    }

    public function forceDelete(AuthUser $authUser, Cooperative $cooperative): bool
    {
        return $authUser->can('ForceDelete:Cooperative');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:Cooperative');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:Cooperative');
    }

    public function replicate(AuthUser $authUser, Cooperative $cooperative): bool
    {
        return $authUser->can('Replicate:Cooperative');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:Cooperative');
    }
}
