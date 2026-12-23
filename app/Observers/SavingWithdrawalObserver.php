<?php

namespace App\Observers;

use App\Models\SavingWithdrawal;
use App\Services\NotificationService;

class SavingWithdrawalObserver
{
    /**
     * Handle the SavingWithdrawal "created" event.
     */
    public function created(SavingWithdrawal $withdrawal): void
    {
        // Send notification to member when withdrawal request is created
        NotificationService::notifyMemberWithdrawalRequested($withdrawal->member, $withdrawal);

        // Send notification to admins about new withdrawal request
        NotificationService::notifyAdminsNewWithdrawal($withdrawal);
    }

    /**
     * Handle the SavingWithdrawal "updated" event.
     */
    public function updated(SavingWithdrawal $withdrawal): void
    {
        // Check if status has changed
        if ($withdrawal->wasChanged('status')) {
            $oldStatus = $withdrawal->getOriginal('status');
            $newStatus = $withdrawal->status;

            // Send appropriate notification based on status change
            switch ($newStatus) {
                case 'approved':
                    if ($oldStatus === 'requested') {
                        NotificationService::notifyMemberWithdrawalApproved($withdrawal->member, $withdrawal);
                    }
                    break;

                case 'rejected':
                    if (in_array($oldStatus, ['requested', 'approved'], true)) {
                        NotificationService::notifyMemberWithdrawalRejected($withdrawal->member, $withdrawal);
                    }
                    break;

                case 'disbursed':
                    if ($oldStatus === 'approved') {
                        NotificationService::notifyMemberWithdrawalDisbursed($withdrawal->member, $withdrawal);
                    }
                    break;

                case 'cancelled':
                    if ($oldStatus === 'requested') {
                        NotificationService::notifyMemberWithdrawalCancelled($withdrawal->member, $withdrawal);
                    }
                    break;
            }
        }
    }

    /**
     * Handle the SavingWithdrawal "deleted" event.
     */
    public function deleted(SavingWithdrawal $withdrawal): void
    {
        // If withdrawal is soft deleted and was in 'requested' status, notify cancellation
        if ($withdrawal->status === 'requested') {
            NotificationService::notifyMemberWithdrawalCancelled($withdrawal->member, $withdrawal);
        }
    }
}
