<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\CourierEducationContent;
use Illuminate\Auth\Access\HandlesAuthorization;

class CourierEducationContentPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:CourierEducationContent');
    }

    public function view(AuthUser $authUser, CourierEducationContent $courierEducationContent): bool
    {
        return $authUser->can('View:CourierEducationContent');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:CourierEducationContent');
    }

    public function update(AuthUser $authUser, CourierEducationContent $courierEducationContent): bool
    {
        return $authUser->can('Update:CourierEducationContent');
    }

    public function delete(AuthUser $authUser, CourierEducationContent $courierEducationContent): bool
    {
        return $authUser->can('Delete:CourierEducationContent');
    }

    public function restore(AuthUser $authUser, CourierEducationContent $courierEducationContent): bool
    {
        return $authUser->can('Restore:CourierEducationContent');
    }

    public function forceDelete(AuthUser $authUser, CourierEducationContent $courierEducationContent): bool
    {
        return $authUser->can('ForceDelete:CourierEducationContent');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:CourierEducationContent');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:CourierEducationContent');
    }

    public function replicate(AuthUser $authUser, CourierEducationContent $courierEducationContent): bool
    {
        return $authUser->can('Replicate:CourierEducationContent');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:CourierEducationContent');
    }

}