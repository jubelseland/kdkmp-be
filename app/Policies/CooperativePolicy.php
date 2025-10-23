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
        return $authUser->can('ViewAny:Cooperative');
    }

    public function view(AuthUser $authUser, Cooperative $cooperative): bool
    {
        return $authUser->can('View:Cooperative');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Cooperative');
    }

    public function update(AuthUser $authUser, Cooperative $cooperative): bool
    {
        return $authUser->can('Update:Cooperative');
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