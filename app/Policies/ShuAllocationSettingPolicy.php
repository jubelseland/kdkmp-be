<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\ShuAllocationSetting;
use Illuminate\Auth\Access\HandlesAuthorization;

class ShuAllocationSettingPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ShuAllocationSetting');
    }

    public function view(AuthUser $authUser, ShuAllocationSetting $shuAllocationSetting): bool
    {
        return $authUser->can('View:ShuAllocationSetting');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ShuAllocationSetting');
    }

    public function update(AuthUser $authUser, ShuAllocationSetting $shuAllocationSetting): bool
    {
        return $authUser->can('Update:ShuAllocationSetting');
    }

    public function delete(AuthUser $authUser, ShuAllocationSetting $shuAllocationSetting): bool
    {
        return $authUser->can('Delete:ShuAllocationSetting');
    }

    public function restore(AuthUser $authUser, ShuAllocationSetting $shuAllocationSetting): bool
    {
        return $authUser->can('Restore:ShuAllocationSetting');
    }

    public function forceDelete(AuthUser $authUser, ShuAllocationSetting $shuAllocationSetting): bool
    {
        return $authUser->can('ForceDelete:ShuAllocationSetting');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:ShuAllocationSetting');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:ShuAllocationSetting');
    }

    public function replicate(AuthUser $authUser, ShuAllocationSetting $shuAllocationSetting): bool
    {
        return $authUser->can('Replicate:ShuAllocationSetting');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:ShuAllocationSetting');
    }

}