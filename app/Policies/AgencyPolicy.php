<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Agency;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class AgencyPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Agency');
    }

    public function view(AuthUser $authUser, Agency $agency): bool
    {
        return $authUser->can('View:Agency');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Agency');
    }

    public function update(AuthUser $authUser, Agency $agency): bool
    {
        return $authUser->can('Update:Agency');
    }

    public function delete(AuthUser $authUser, Agency $agency): bool
    {
        return $authUser->can('Delete:Agency');
    }
}
