<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CooperativeType;
use App\Models\CooperativeDocument;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class CooperativeDocumentPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:CooperativeDocument');
    }

    public function view(AuthUser $authUser, CooperativeDocument $cooperativeDocument): bool
    {
        if (! $authUser->can('View:CooperativeDocument')) {
            return false;
        }

        return $this->canAccessOwnerCooperative($authUser, $cooperativeDocument);
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:CooperativeDocument');
    }

    public function update(AuthUser $authUser, CooperativeDocument $cooperativeDocument): bool
    {
        if (! $authUser->can('Update:CooperativeDocument')) {
            return false;
        }

        return $this->canAccessOwnerCooperative($authUser, $cooperativeDocument);
    }

    public function delete(AuthUser $authUser, CooperativeDocument $cooperativeDocument): bool
    {
        if (! $authUser->can('Delete:CooperativeDocument')) {
            return false;
        }

        return $this->canAccessOwnerCooperative($authUser, $cooperativeDocument);
    }

    /**
     * Dinas/ops: semua KDKMP. Admin koperasi: koperasinya sendiri saja.
     * Pimpinan: hanya diberi permission View — dibatasi lagi ke tipe KDKMP di sini.
     */
    private function canAccessOwnerCooperative(AuthUser $authUser, CooperativeDocument $cooperativeDocument): bool
    {
        $isSuperAdmin = method_exists($authUser, 'isSuperAdmin') && $authUser->isSuperAdmin();
        $hasSuperAdminRole = method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin');
        $isDinas = method_exists($authUser, 'isDinas') && $authUser->isDinas();

        if ($isSuperAdmin || $hasSuperAdminRole || $isDinas) {
            return true;
        }

        if (method_exists($authUser, 'isPimpinan') && $authUser->isPimpinan()) {
            return $cooperativeDocument->cooperative?->type === CooperativeType::KDKMP;
        }

        return $authUser->cooperative_id === $cooperativeDocument->cooperative_id;
    }
}
