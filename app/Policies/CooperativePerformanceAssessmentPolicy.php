<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CooperativeType;
use App\Models\CooperativePerformanceAssessment;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

/**
 * Skor indikator kinerja MVP — input dinas; pimpinan read-only.
 */
class CooperativePerformanceAssessmentPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:CooperativePerformanceAssessment')
            && ! $this->isCooperativeAffiliated($authUser);
    }

    public function view(AuthUser $authUser, CooperativePerformanceAssessment $assessment): bool
    {
        if (! $authUser->can('View:CooperativePerformanceAssessment')) {
            return false;
        }

        if (method_exists($authUser, 'isPimpinan') && $authUser->isPimpinan()) {
            return $assessment->cooperative?->type === CooperativeType::KDKMP;
        }

        return ! $this->isCooperativeAffiliated($authUser);
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:CooperativePerformanceAssessment')
            && ! $this->isCooperativeAffiliated($authUser);
    }

    public function update(AuthUser $authUser, CooperativePerformanceAssessment $assessment): bool
    {
        return $authUser->can('Update:CooperativePerformanceAssessment')
            && ! $this->isCooperativeAffiliated($authUser);
    }

    public function delete(AuthUser $authUser, CooperativePerformanceAssessment $assessment): bool
    {
        return $authUser->can('Delete:CooperativePerformanceAssessment')
            && ! $this->isCooperativeAffiliated($authUser);
    }

    private function isCooperativeAffiliated(AuthUser $authUser): bool
    {
        return method_exists($authUser, 'isCooperativeUser') && $authUser->isCooperativeUser();
    }
}
