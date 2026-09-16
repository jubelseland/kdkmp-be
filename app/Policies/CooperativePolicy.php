<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class CooperativePolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Cooperative');
    }

    public function view(AuthUser $authUser, Cooperative $cooperative): bool
    {
        if (! $authUser->can('View:Cooperative')) {
            return false;
        }

        $isSuperAdmin = method_exists($authUser, 'isSuperAdmin') && $authUser->isSuperAdmin();
        $hasSuperAdminRole = method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin');

        if ($isSuperAdmin || $hasSuperAdminRole) {
            return true;
        }

        // Portal pimpinan: read-only lintas KDKMP, bukan cuma koperasi sendiri.
        if (method_exists($authUser, 'isPimpinan') && $authUser->isPimpinan()) {
            return $cooperative->type === CooperativeType::KDKMP;
        }

        // Dinas/pembina: lintas koperasi di workspace dinas (panel sudah scope KDKMP vs Umum).
        if (method_exists($authUser, 'isDinas') && $authUser->isDinas()) {
            return true;
        }

        return $authUser->cooperative_id === $cooperative->id;
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Cooperative');
    }

    public function update(AuthUser $authUser, Cooperative $cooperative): bool
    {
        if (! $authUser->can('Update:Cooperative')) {
            return false;
        }

        $isSuperAdmin = method_exists($authUser, 'isSuperAdmin') && $authUser->isSuperAdmin();
        $hasSuperAdminRole = method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin');

        if ($isSuperAdmin || $hasSuperAdminRole) {
            return true;
        }

        // Dinas/pembina: izin Shield berlaku lintas KDKMP (bukan hanya cooperative_id sendiri).
        if (method_exists($authUser, 'isDinas') && $authUser->isDinas()) {
            return true;
        }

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
