<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\ShuPeriod;
use Illuminate\Auth\Access\HandlesAuthorization;

class ShuPeriodPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ShuPeriod');
    }

    public function view(AuthUser $authUser, ShuPeriod $shuPeriod): bool
    {
        return $authUser->can('View:ShuPeriod');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ShuPeriod');
    }

    public function update(AuthUser $authUser, ShuPeriod $shuPeriod): bool
    {
        return $authUser->can('Update:ShuPeriod');
    }

    public function delete(AuthUser $authUser, ShuPeriod $shuPeriod): bool
    {
        return $authUser->can('Delete:ShuPeriod');
    }

    public function restore(AuthUser $authUser, ShuPeriod $shuPeriod): bool
    {
        return $authUser->can('Restore:ShuPeriod');
    }

    public function forceDelete(AuthUser $authUser, ShuPeriod $shuPeriod): bool
    {
        return $authUser->can('ForceDelete:ShuPeriod');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:ShuPeriod');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:ShuPeriod');
    }

    public function replicate(AuthUser $authUser, ShuPeriod $shuPeriod): bool
    {
        return $authUser->can('Replicate:ShuPeriod');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:ShuPeriod');
    }

}