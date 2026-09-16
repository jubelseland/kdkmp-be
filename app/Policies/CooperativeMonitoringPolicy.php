<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CooperativeType;
use App\Models\CooperativeMonitoring;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

/**
 * Input murni dinas — admin koperasi tidak diberi akses sama sekali (beda dari
 * CooperativeDocumentPolicy). Lihat docs/product/portal-pimpinan.md Prinsip #1.
 */
class CooperativeMonitoringPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:CooperativeMonitoring') && ! $this->isCooperativeAffiliated($authUser);
    }

    public function view(AuthUser $authUser, CooperativeMonitoring $cooperativeMonitoring): bool
    {
        if (! $authUser->can('View:CooperativeMonitoring')) {
            return false;
        }

        if (method_exists($authUser, 'isPimpinan') && $authUser->isPimpinan()) {
            return $cooperativeMonitoring->cooperative?->type === CooperativeType::KDKMP;
        }

        // Input & lihat hasil monitoring murni urusan dinas — koperasi yang dinilai
        // tidak otomatis melihat catatan internal dinas soal dirinya sendiri.
        return ! $this->isCooperativeAffiliated($authUser);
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
