<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SimkopdesOutbox;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class SimkopdesOutboxPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:SimkopdesOutbox');
    }

    public function view(AuthUser $authUser, SimkopdesOutbox $simkopdesOutbox): bool
    {
        return $authUser->can('View:SimkopdesOutbox');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:SimkopdesOutbox');
    }

    public function update(AuthUser $authUser, SimkopdesOutbox $simkopdesOutbox): bool
    {
        return $authUser->can('Update:SimkopdesOutbox');
    }

    public function delete(AuthUser $authUser, SimkopdesOutbox $simkopdesOutbox): bool
    {
        return $authUser->can('Delete:SimkopdesOutbox');
    }

    public function restore(AuthUser $authUser, SimkopdesOutbox $simkopdesOutbox): bool
    {
        return $authUser->can('Restore:SimkopdesOutbox');
    }

    public function forceDelete(AuthUser $authUser, SimkopdesOutbox $simkopdesOutbox): bool
    {
        return $authUser->can('ForceDelete:SimkopdesOutbox');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:SimkopdesOutbox');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:SimkopdesOutbox');
    }

    public function replicate(AuthUser $authUser, SimkopdesOutbox $simkopdesOutbox): bool
    {
        return $authUser->can('Replicate:SimkopdesOutbox');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:SimkopdesOutbox');
    }
}
