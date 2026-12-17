<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SavingWithdrawal;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class SavingWithdrawalPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:SavingWithdrawal');
    }

    public function view(AuthUser $authUser, SavingWithdrawal $savingWithdrawal): bool
    {
        return $authUser->can('View:SavingWithdrawal');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:SavingWithdrawal');
    }

    public function update(AuthUser $authUser, SavingWithdrawal $savingWithdrawal): bool
    {
        return $authUser->can('Update:SavingWithdrawal');
    }

    public function delete(AuthUser $authUser, SavingWithdrawal $savingWithdrawal): bool
    {
        return $authUser->can('Delete:SavingWithdrawal');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('Delete:SavingWithdrawal');
    }

    public function restore(AuthUser $authUser, SavingWithdrawal $savingWithdrawal): bool
    {
        return $authUser->can('Restore:SavingWithdrawal');
    }

    public function forceDelete(AuthUser $authUser, SavingWithdrawal $savingWithdrawal): bool
    {
        return $authUser->can('ForceDelete:SavingWithdrawal');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:SavingWithdrawal');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:SavingWithdrawal');
    }

    public function replicate(AuthUser $authUser, SavingWithdrawal $savingWithdrawal): bool
    {
        return $authUser->can('Replicate:SavingWithdrawal');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:SavingWithdrawal');
    }
}
