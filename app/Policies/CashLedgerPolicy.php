<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\CashLedger;
use Illuminate\Auth\Access\HandlesAuthorization;

class CashLedgerPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:CashLedger');
    }

    public function view(AuthUser $authUser, CashLedger $cashLedger): bool
    {
        return $authUser->can('View:CashLedger');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:CashLedger');
    }

    public function update(AuthUser $authUser, CashLedger $cashLedger): bool
    {
        return $authUser->can('Update:CashLedger');
    }

    public function delete(AuthUser $authUser, CashLedger $cashLedger): bool
    {
        return $authUser->can('Delete:CashLedger');
    }

    public function restore(AuthUser $authUser, CashLedger $cashLedger): bool
    {
        return $authUser->can('Restore:CashLedger');
    }

    public function forceDelete(AuthUser $authUser, CashLedger $cashLedger): bool
    {
        return $authUser->can('ForceDelete:CashLedger');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:CashLedger');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:CashLedger');
    }

    public function replicate(AuthUser $authUser, CashLedger $cashLedger): bool
    {
        return $authUser->can('Replicate:CashLedger');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:CashLedger');
    }

}