<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\LoanSchedule;
use Illuminate\Auth\Access\HandlesAuthorization;

class LoanSchedulePolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:LoanSchedule');
    }

    public function view(AuthUser $authUser, LoanSchedule $loanSchedule): bool
    {
        return $authUser->can('View:LoanSchedule');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:LoanSchedule');
    }

    public function update(AuthUser $authUser, LoanSchedule $loanSchedule): bool
    {
        return $authUser->can('Update:LoanSchedule');
    }

    public function delete(AuthUser $authUser, LoanSchedule $loanSchedule): bool
    {
        return $authUser->can('Delete:LoanSchedule');
    }

    public function restore(AuthUser $authUser, LoanSchedule $loanSchedule): bool
    {
        return $authUser->can('Restore:LoanSchedule');
    }

    public function forceDelete(AuthUser $authUser, LoanSchedule $loanSchedule): bool
    {
        return $authUser->can('ForceDelete:LoanSchedule');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:LoanSchedule');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:LoanSchedule');
    }

    public function replicate(AuthUser $authUser, LoanSchedule $loanSchedule): bool
    {
        return $authUser->can('Replicate:LoanSchedule');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:LoanSchedule');
    }

}