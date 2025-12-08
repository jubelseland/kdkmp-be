<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\MemberResignation;
use Illuminate\Auth\Access\HandlesAuthorization;

class MemberResignationPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:MemberResignation');
    }

    public function view(AuthUser $authUser, MemberResignation $memberResignation): bool
    {
        return $authUser->can('View:MemberResignation');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:MemberResignation');
    }

    public function update(AuthUser $authUser, MemberResignation $memberResignation): bool
    {
        return $authUser->can('Update:MemberResignation');
    }

    public function delete(AuthUser $authUser, MemberResignation $memberResignation): bool
    {
        return $authUser->can('Delete:MemberResignation');
    }

    public function restore(AuthUser $authUser, MemberResignation $memberResignation): bool
    {
        return $authUser->can('Restore:MemberResignation');
    }

    public function forceDelete(AuthUser $authUser, MemberResignation $memberResignation): bool
    {
        return $authUser->can('ForceDelete:MemberResignation');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:MemberResignation');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:MemberResignation');
    }

    public function replicate(AuthUser $authUser, MemberResignation $memberResignation): bool
    {
        return $authUser->can('Replicate:MemberResignation');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:MemberResignation');
    }

}