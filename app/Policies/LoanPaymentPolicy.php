<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\LoanPayment;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class LoanPaymentPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:LoanPayment');
    }

    public function view(AuthUser $authUser, LoanPayment $loanPayment): bool
    {
        return $authUser->can('View:LoanPayment');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:LoanPayment');
    }

    public function update(AuthUser $authUser, LoanPayment $loanPayment): bool
    {
        return $authUser->can('Update:LoanPayment');
    }

    public function delete(AuthUser $authUser, LoanPayment $loanPayment): bool
    {
        return $authUser->can('Delete:LoanPayment') && ! $loanPayment->isDeletionLocked();
    }

    public function restore(AuthUser $authUser, LoanPayment $loanPayment): bool
    {
        return $authUser->can('Restore:LoanPayment');
    }

    public function forceDelete(AuthUser $authUser, LoanPayment $loanPayment): bool
    {
        return $authUser->can('ForceDelete:LoanPayment') && ! $loanPayment->isDeletionLocked();
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:LoanPayment');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:LoanPayment');
    }

    public function replicate(AuthUser $authUser, LoanPayment $loanPayment): bool
    {
        return $authUser->can('Replicate:LoanPayment');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:LoanPayment');
    }
}
