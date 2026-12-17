<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MemberReceivable;
use App\Models\User;
use App\Services\MemberCreditService;
use App\Support\SafePermission;

/**
 * Tagihan piutang anggota: dilihat pengurus toko dan bendahara; dihapus buku hanya oleh bendahara.
 * Tagihan tidak pernah dihapus atau diubah langsung.
 */
class MemberReceivablePolicy
{
    public function viewAny(User $user): bool
    {
        return SafePermission::userCanAny($user, [MemberCreditService::PERMISSION_VIEW_REPORT, MemberCreditService::PERMISSION_RECEIVE_PAYMENT]);
    }

    public function view(User $user, MemberReceivable $receivable): bool
    {
        return (int) $receivable->cooperative_id === (int) $user->cooperative_id && $this->viewAny($user);
    }

    public function writeOff(User $user, MemberReceivable $receivable): bool
    {
        return (int) $receivable->cooperative_id === (int) $user->cooperative_id
            && $receivable->isOpen()
            && SafePermission::userCanAny($user, [MemberCreditService::PERMISSION_WRITE_OFF]);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, MemberReceivable $receivable): bool
    {
        return false;
    }

    public function delete(User $user, MemberReceivable $receivable): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
