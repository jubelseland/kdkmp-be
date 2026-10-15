<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CooperativeType;
use App\Models\CooperativeMonitoring;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

/**
 * Input & ubah murni dinas. Koperasi hanya boleh MELIHAT monitoring miliknya sendiri
 * (monitoring dua arah, permintaan dinas) bila role-nya diberi permission View lewat Shield.
 */
class CooperativeMonitoringPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:CooperativeMonitoring');
    }

    public function view(AuthUser $authUser, CooperativeMonitoring $cooperativeMonitoring): bool
    {
        if (! $authUser->can('View:CooperativeMonitoring')) {
            return false;
        }

        if (method_exists($authUser, 'isPimpinan') && $authUser->isPimpinan()) {
            return $cooperativeMonitoring->cooperative?->type === CooperativeType::KDKMP;
        }

        if ($this->isCooperativeAffiliated($authUser)) {
            return $authUser->cooperative_id !== null
                && (int) $authUser->cooperative_id === (int) $cooperativeMonitoring->cooperative_id;
        }

        return true;
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:CooperativeMonitoring') && ! $this->isCooperativeAffiliated($authUser);
    }

    public function update(AuthUser $authUser, CooperativeMonitoring $cooperativeMonitoring): bool
    {
        return $authUser->can('Update:CooperativeMonitoring') && ! $this->isCooperativeAffiliated($authUser);
    }

    public function delete(AuthUser $authUser, CooperativeMonitoring $cooperativeMonitoring): bool
    {
        return $authUser->can('Delete:CooperativeMonitoring') && ! $this->isCooperativeAffiliated($authUser);
    }

    private function isCooperativeAffiliated(AuthUser $authUser): bool
    {
        return method_exists($authUser, 'isCooperativeUser') && $authUser->isCooperativeUser();
    }
}
