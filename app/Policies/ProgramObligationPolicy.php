<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\ProgramObligation;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProgramObligationPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ProgramObligation');
    }

    public function view(AuthUser $authUser, ProgramObligation $programObligation): bool
    {
        return $authUser->can('View:ProgramObligation');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ProgramObligation');
    }

    public function update(AuthUser $authUser, ProgramObligation $programObligation): bool
    {
        return $authUser->can('Update:ProgramObligation');
    }

    public function delete(AuthUser $authUser, ProgramObligation $programObligation): bool
    {
        return $authUser->can('Delete:ProgramObligation');
    }

    public function restore(AuthUser $authUser, ProgramObligation $programObligation): bool
    {
        return $authUser->can('Restore:ProgramObligation');
    }

    public function forceDelete(AuthUser $authUser, ProgramObligation $programObligation): bool
    {
        return $authUser->can('ForceDelete:ProgramObligation');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:ProgramObligation');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:ProgramObligation');
    }

    public function replicate(AuthUser $authUser, ProgramObligation $programObligation): bool
    {
        return $authUser->can('Replicate:ProgramObligation');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:ProgramObligation');
    }

}