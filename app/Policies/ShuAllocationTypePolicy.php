<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\ShuAllocationType;
use Illuminate\Auth\Access\HandlesAuthorization;

class ShuAllocationTypePolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ShuAllocationType');
    }

    public function view(AuthUser $authUser, ShuAllocationType $shuAllocationType): bool
    {
        return $authUser->can('View:ShuAllocationType');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ShuAllocationType');
    }

    public function update(AuthUser $authUser, ShuAllocationType $shuAllocationType): bool
    {
        return $authUser->can('Update:ShuAllocationType');
    }

    public function delete(AuthUser $authUser, ShuAllocationType $shuAllocationType): bool
    {
        return $authUser->can('Delete:ShuAllocationType');
    }

    public function restore(AuthUser $authUser, ShuAllocationType $shuAllocationType): bool
    {
        return $authUser->can('Restore:ShuAllocationType');
    }

    public function forceDelete(AuthUser $authUser, ShuAllocationType $shuAllocationType): bool
    {
        return $authUser->can('ForceDelete:ShuAllocationType');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:ShuAllocationType');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:ShuAllocationType');
    }

    public function replicate(AuthUser $authUser, ShuAllocationType $shuAllocationType): bool
    {
        return $authUser->can('Replicate:ShuAllocationType');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:ShuAllocationType');
    }

}