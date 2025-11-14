<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\DeliverySetting;
use Illuminate\Auth\Access\HandlesAuthorization;

class DeliverySettingPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:DeliverySetting');
    }

    public function view(AuthUser $authUser, DeliverySetting $deliverySetting): bool
    {
        return $authUser->can('View:DeliverySetting');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:DeliverySetting');
    }

    public function update(AuthUser $authUser, DeliverySetting $deliverySetting): bool
    {
        return $authUser->can('Update:DeliverySetting');
    }

    public function delete(AuthUser $authUser, DeliverySetting $deliverySetting): bool
    {
        return $authUser->can('Delete:DeliverySetting');
    }

    public function restore(AuthUser $authUser, DeliverySetting $deliverySetting): bool
    {
        return $authUser->can('Restore:DeliverySetting');
    }

    public function forceDelete(AuthUser $authUser, DeliverySetting $deliverySetting): bool
    {
        return $authUser->can('ForceDelete:DeliverySetting');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:DeliverySetting');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:DeliverySetting');
    }

    public function replicate(AuthUser $authUser, DeliverySetting $deliverySetting): bool
    {
        return $authUser->can('Replicate:DeliverySetting');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:DeliverySetting');
    }

}