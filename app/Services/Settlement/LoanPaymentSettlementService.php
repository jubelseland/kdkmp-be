<?php

namespace App\Services\Settlement;

use App\Helpers\NumberGenerator;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\LoanSchedule;
use App\Services\NotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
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

            if ($schedule->status === 'paid') {
                throw new RuntimeException('Jadwal angsuran ini sudah lunas, pembayaran tidak dapat dikonfirmasi lagi.');
            }

            $lateFee = (float) $payment->late_fee_payment;
            $installmentPaid = (float) $payment->amount - $lateFee;

            $payment->update([
                'status' => 'confirmed',
                'principal_payment' => $schedule->principal_amount,
                'interest_payment' => $schedule->interest_amount,
                'late_fee_payment' => $lateFee,
                'processed_by' => $processedById,
                'processed_at' => now(),
            ]);

            $paidAmount = (float) $schedule->paid_amount + $installmentPaid;
            $penaltyPaid = (float) $schedule->penalty_paid + $lateFee;

            $schedule->update([
                'paid_amount' => $paidAmount,
                'remaining_amount' => max(0, (float) $schedule->total_amount - $paidAmount),
                'penalty_paid' => $penaltyPaid,
                'penalty_remaining' => max(0, (float) $schedule->penalty_fee - $penaltyPaid),
                'status' => 'paid',
                'paid_date' => now()->toDateString(),
            ]);

            $payment->loadMissing('loan');

            if ($payment->loan) {
                $this->completeLoanWhenFullyPaid((int) $payment->loan_id);

                NotificationService::notifyMemberLoanPaymentConfirmed($payment->loan, $payment);
            }

            return $payment->fresh();
        });
    }

    /**
     * Tandai jadwal angsuran lunas dari admin Filament (buat payment confirmed).
     *
     * @param  Collection<int, LoanSchedule>|iterable<LoanSchedule>  $schedules
     * @param  array{payment_date: string, payment_method_id: int, notes?: string|null}  $data
     * @return array{paid_count: int, already_paid_count: int, total_amount: float}
     */
    public function markSchedulesPaid(iterable $schedules, array $data, ?int $processedById = null): array
    {
        $processedById ??= Auth::id();
        $records = Collection::make($schedules)->values();

        return DB::transaction(function () use ($records, $data, $processedById): array {
            $paidCount = 0;
            $alreadyPaidCount = 0;
            $totalAmount = 0.0;
            $loanIds = [];

            foreach ($records as $record) {
                $schedule = LoanSchedule::query()->lockForUpdate()->findOrFail($record->id);

                if ($schedule->status === 'paid') {
                    $alreadyPaidCount++;

                    continue;
                }

                $lateFee = (float) $schedule->penalty_remaining;

                $schedule->update([
                    'status' => 'paid',
                    'paid_amount' => $schedule->total_amount,
                    'remaining_amount' => 0,
                    'penalty_paid' => (float) $schedule->penalty_paid + $lateFee,
                    'penalty_remaining' => 0,
                    'paid_date' => $data['payment_date'],
                ]);

                LoanPayment::query()->create([
                    'cooperative_id' => $schedule->cooperative_id,
                    'loan_id' => $schedule->loan_id,
                    'loan_schedule_id' => $schedule->id,
                    'reference_number' => NumberGenerator::generateLoanPaymentReference((int) $schedule->cooperative_id),
                    'amount' => (float) $schedule->total_amount + $lateFee,
                    'payment_date' => $data['payment_date'],
                    'payment_method_id' => $data['payment_method_id'],
                    'principal_payment' => $schedule->principal_amount,
                    'interest_payment' => $schedule->interest_amount,
                    'late_fee_payment' => $lateFee,
                    'status' => 'confirmed',
                    'notes' => $data['notes'] ?? null,
                    'processed_by' => $processedById,
                    'processed_at' => now(),
                ]);

                $totalAmount += (float) $schedule->total_amount + $lateFee;
                $loanIds[] = (int) $schedule->loan_id;
                $paidCount++;
            }

            foreach (array_unique($loanIds) as $loanId) {
                $this->completeLoanWhenFullyPaid($loanId);
            }

            return [
                'paid_count' => $paidCount,
                'already_paid_count' => $alreadyPaidCount,
                'total_amount' => $totalAmount,
            ];
        });
    }

    /**
     * Tandai pinjaman aktif sebagai selesai bila seluruh jadwal angsurannya sudah lunas.
     */
    private function completeLoanWhenFullyPaid(int $loanId): void
    {
        $loan = Loan::query()->lockForUpdate()->find($loanId);

        if ($loan === null || ! in_array($loan->status, ['active', 'defaulted'], true)) {
            return;
        }

        $hasUnpaidSchedule = $loan->loanSchedules()->where('status', '!=', 'paid')->exists();

        if (! $hasUnpaidSchedule && $loan->loanSchedules()->exists()) {
            $loan->update(['status' => 'completed']);
        }
    }
}
