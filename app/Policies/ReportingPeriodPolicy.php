<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ReportingPeriod;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class ReportingPeriodPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ReportingPeriod');
    }

    public function view(AuthUser $authUser, ReportingPeriod $reportingPeriod): bool
    {
        return $authUser->can('View:ReportingPeriod');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ReportingPeriod');
    }

    public function update(AuthUser $authUser, ReportingPeriod $reportingPeriod): bool
    {
        if (! $authUser->can('Update:ReportingPeriod')) {
            return false;
        }

        // Periode yang sudah terkunci tidak boleh diubah lagi — angka pimpinan harus stabil.
        return $reportingPeriod->isOpen();
    }

    public function delete(AuthUser $authUser, ReportingPeriod $reportingPeriod): bool
    {
        if (! $authUser->can('Delete:ReportingPeriod')) {
            return false;
        }

        return $reportingPeriod->isOpen();
    }
}
