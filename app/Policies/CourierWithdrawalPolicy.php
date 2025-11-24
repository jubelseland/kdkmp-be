<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\CourierWithdrawal;
use Illuminate\Auth\Access\HandlesAuthorization;

class CourierWithdrawalPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:CourierWithdrawal');
    }

    public function view(AuthUser $authUser, CourierWithdrawal $courierWithdrawal): bool
    {
        return $authUser->can('View:CourierWithdrawal');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:CourierWithdrawal');
    }

    public function update(AuthUser $authUser, CourierWithdrawal $courierWithdrawal): bool
    {
        return $authUser->can('Update:CourierWithdrawal');
    }

    public function delete(AuthUser $authUser, CourierWithdrawal $courierWithdrawal): bool
    {
        return $authUser->can('Delete:CourierWithdrawal');
    }

    public function restore(AuthUser $authUser, CourierWithdrawal $courierWithdrawal): bool
    {
        return $authUser->can('Restore:CourierWithdrawal');
    }

    public function forceDelete(AuthUser $authUser, CourierWithdrawal $courierWithdrawal): bool
    {
        return $authUser->can('ForceDelete:CourierWithdrawal');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:CourierWithdrawal');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:CourierWithdrawal');
    }

    public function replicate(AuthUser $authUser, CourierWithdrawal $courierWithdrawal): bool
    {
        return $authUser->can('Replicate:CourierWithdrawal');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:CourierWithdrawal');
    }

}