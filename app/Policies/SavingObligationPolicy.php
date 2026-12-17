<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SavingObligation;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class SavingObligationPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:SavingObligation');
    }

    public function view(AuthUser $authUser, SavingObligation $savingObligation): bool
    {
        return $authUser->can('View:SavingObligation');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:SavingObligation');
    }

    public function update(AuthUser $authUser, SavingObligation $savingObligation): bool
    {
        return $authUser->can('Update:SavingObligation');
    }

    public function delete(AuthUser $authUser, SavingObligation $savingObligation): bool
    {
        return $authUser->can('Delete:SavingObligation');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('Delete:SavingObligation');
    }

    public function restore(AuthUser $authUser, SavingObligation $savingObligation): bool
    {
        return $authUser->can('Restore:SavingObligation');
    }

    public function forceDelete(AuthUser $authUser, SavingObligation $savingObligation): bool
    {
        return $authUser->can('ForceDelete:SavingObligation');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:SavingObligation');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:SavingObligation');
    }

    public function replicate(AuthUser $authUser, SavingObligation $savingObligation): bool
    {
        return $authUser->can('Replicate:SavingObligation');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:SavingObligation');
    }
}
