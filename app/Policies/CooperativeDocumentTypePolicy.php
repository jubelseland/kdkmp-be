<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CooperativeDocumentType;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class CooperativeDocumentTypePolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:CooperativeDocumentType');
    }

    public function view(AuthUser $authUser, CooperativeDocumentType $cooperativeDocumentType): bool
    {
        return $authUser->can('View:CooperativeDocumentType');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:CooperativeDocumentType');
    }

    public function update(AuthUser $authUser, CooperativeDocumentType $cooperativeDocumentType): bool
    {
        return $authUser->can('Update:CooperativeDocumentType');
    }

    public function delete(AuthUser $authUser, CooperativeDocumentType $cooperativeDocumentType): bool
    {
        return $authUser->can('Delete:CooperativeDocumentType');
    }
}
