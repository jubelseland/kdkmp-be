<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\ProgramPackage;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProgramPackagePolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ProgramPackage');
    }

    public function view(AuthUser $authUser, ProgramPackage $programPackage): bool
    {
        return $authUser->can('View:ProgramPackage');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ProgramPackage');
    }

    public function update(AuthUser $authUser, ProgramPackage $programPackage): bool
    {
        return $authUser->can('Update:ProgramPackage');
    }

    public function delete(AuthUser $authUser, ProgramPackage $programPackage): bool
    {
        return $authUser->can('Delete:ProgramPackage');
    }

    public function restore(AuthUser $authUser, ProgramPackage $programPackage): bool
    {
        return $authUser->can('Restore:ProgramPackage');
    }

    public function forceDelete(AuthUser $authUser, ProgramPackage $programPackage): bool
    {
        return $authUser->can('ForceDelete:ProgramPackage');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:ProgramPackage');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:ProgramPackage');
    }

    public function replicate(AuthUser $authUser, ProgramPackage $programPackage): bool
    {
        return $authUser->can('Replicate:ProgramPackage');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:ProgramPackage');
    }

}