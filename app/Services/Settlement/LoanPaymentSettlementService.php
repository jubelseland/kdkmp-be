<?php

namespace App\Services\Settlement;

use App\Models\LoanPayment;
use App\Models\LoanSchedule;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LoanPaymentSettlementService
{
    public function confirm(LoanPayment $payment, ?int $processedById = null): LoanPayment
    {
        return DB::transaction(function () use ($payment, $processedById): LoanPayment {
            $payment->refresh();

            if ($payment->status === 'confirmed') {
                return $payment;
            }

            $schedule = LoanSchedule::query()->lockForUpdate()->find($payment->loan_schedule_id);

            if (! $schedule) {
                throw new RuntimeException('Jadwal angsuran tidak ditemukan.');
            }

            $payment->update([
                'status' => 'confirmed',
                'principal_payment' => $schedule->principal_amount,
                'interest_payment' => $schedule->interest_amount,
                'late_fee_payment' => 0,
                'processed_by' => $processedById,
                'processed_at' => now(),
            ]);

            $schedule->update([
                'paid_amount' => $schedule->paid_amount + $payment->amount,
                'remaining_amount' => $schedule->total_amount - ($schedule->paid_amount + $payment->amount),
                'status' => 'paid',
                'paid_date' => now()->toDateString(),
            ]);

            $payment->loadMissing('loan');

            if ($payment->loan) {
                NotificationService::notifyMemberLoanPaymentConfirmed($payment->loan, $payment);
            }

            return $payment->fresh();
        });
    }
}
