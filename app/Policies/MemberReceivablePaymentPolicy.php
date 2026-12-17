<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MemberReceivablePayment;
use App\Models\User;
use App\Services\MemberCreditService;
use App\Support\SafePermission;

/**
 * Pelunasan piutang anggota: diterima kasir, pengurus toko, dan bendahara; dibatalkan hanya oleh bendahara.
 * Pembayaran tidak pernah dihapus.
 */
class MemberReceivablePaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return SafePermission::userCanAny($user, [MemberCreditService::PERMISSION_RECEIVE_PAYMENT, MemberCreditService::PERMISSION_VIEW_REPORT]);
    }

    public function view(User $user, MemberReceivablePayment $payment): bool
    {
        return (int) $payment->cooperative_id === (int) $user->cooperative_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return SafePermission::userCanAny($user, [MemberCreditService::PERMISSION_RECEIVE_PAYMENT]);
    }

    public function confirm(User $user, MemberReceivablePayment $payment): bool
    {
        return (int) $payment->cooperative_id === (int) $user->cooperative_id
            && $payment->status === MemberReceivablePayment::STATUS_PENDING
            && SafePermission::userCanAny($user, [MemberCreditService::PERMISSION_RECEIVE_PAYMENT]);
    }

    public function cancel(User $user, MemberReceivablePayment $payment): bool
    {
        return (int) $payment->cooperative_id === (int) $user->cooperative_id
            && ! $payment->isRefund()
            && $payment->status !== MemberReceivablePayment::STATUS_CANCELLED
            && SafePermission::userCanAny($user, [MemberCreditService::PERMISSION_CANCEL_PAYMENT]);
    }

    public function update(User $user, MemberReceivablePayment $payment): bool
    {
        return false;
    }

    public function delete(User $user, MemberReceivablePayment $payment): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
