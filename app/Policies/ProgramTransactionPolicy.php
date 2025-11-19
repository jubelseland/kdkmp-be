<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\ProgramTransaction;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProgramTransactionPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ProgramTransaction');
    }

    public function view(AuthUser $authUser, ProgramTransaction $programTransaction): bool
    {
        return $authUser->can('View:ProgramTransaction');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ProgramTransaction');
    }

    public function update(AuthUser $authUser, ProgramTransaction $programTransaction): bool
    {
        return $authUser->can('Update:ProgramTransaction');
    }

    public function delete(AuthUser $authUser, ProgramTransaction $programTransaction): bool
    {
        return $authUser->can('Delete:ProgramTransaction');
    }

    public function restore(AuthUser $authUser, ProgramTransaction $programTransaction): bool
    {
        return $authUser->can('Restore:ProgramTransaction');
    }

    public function forceDelete(AuthUser $authUser, ProgramTransaction $programTransaction): bool
    {
        return $authUser->can('ForceDelete:ProgramTransaction');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:ProgramTransaction');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:ProgramTransaction');
    }

    public function replicate(AuthUser $authUser, ProgramTransaction $programTransaction): bool
    {
        return $authUser->can('Replicate:ProgramTransaction');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:ProgramTransaction');
    }

}