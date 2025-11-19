<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\ProgramAccount;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProgramAccountPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ProgramAccount');
    }

    public function view(AuthUser $authUser, ProgramAccount $programAccount): bool
    {
        return $authUser->can('View:ProgramAccount');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ProgramAccount');
    }

    public function update(AuthUser $authUser, ProgramAccount $programAccount): bool
    {
        return $authUser->can('Update:ProgramAccount');
    }

    public function delete(AuthUser $authUser, ProgramAccount $programAccount): bool
    {
        return $authUser->can('Delete:ProgramAccount');
    }

    public function restore(AuthUser $authUser, ProgramAccount $programAccount): bool
    {
        return $authUser->can('Restore:ProgramAccount');
    }

    public function forceDelete(AuthUser $authUser, ProgramAccount $programAccount): bool
    {
        return $authUser->can('ForceDelete:ProgramAccount');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:ProgramAccount');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:ProgramAccount');
    }

    public function replicate(AuthUser $authUser, ProgramAccount $programAccount): bool
    {
        return $authUser->can('Replicate:ProgramAccount');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:ProgramAccount');
    }

}