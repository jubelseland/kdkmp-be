<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\CourierWallet;
use Illuminate\Auth\Access\HandlesAuthorization;

class CourierWalletPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:CourierWallet');
    }

    public function view(AuthUser $authUser, CourierWallet $courierWallet): bool
    {
        return $authUser->can('View:CourierWallet');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:CourierWallet');
    }

    public function update(AuthUser $authUser, CourierWallet $courierWallet): bool
    {
        return $authUser->can('Update:CourierWallet');
    }

    public function delete(AuthUser $authUser, CourierWallet $courierWallet): bool
    {
        return $authUser->can('Delete:CourierWallet');
    }

    public function restore(AuthUser $authUser, CourierWallet $courierWallet): bool
    {
        return $authUser->can('Restore:CourierWallet');
    }

    public function forceDelete(AuthUser $authUser, CourierWallet $courierWallet): bool
    {
        return $authUser->can('ForceDelete:CourierWallet');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:CourierWallet');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:CourierWallet');
    }

    public function replicate(AuthUser $authUser, CourierWallet $courierWallet): bool
    {
        return $authUser->can('Replicate:CourierWallet');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:CourierWallet');
    }

}