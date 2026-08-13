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

                $schedule->update([
                    'status' => 'paid',
                    'paid_amount' => $schedule->total_amount,
                    'remaining_amount' => 0,
                    'paid_date' => $data['payment_date'],
                ]);

                LoanPayment::query()->create([
                    'cooperative_id' => $schedule->cooperative_id,
                    'loan_id' => $schedule->loan_id,
                    'loan_schedule_id' => $schedule->id,
                    'reference_number' => NumberGenerator::generateLoanPaymentReference((int) $schedule->cooperative_id),
                    'amount' => $schedule->total_amount,
                    'payment_date' => $data['payment_date'],
                    'payment_method_id' => $data['payment_method_id'],
                    'principal_payment' => $schedule->principal_amount,
                    'interest_payment' => $schedule->interest_amount,
                    'status' => 'confirmed',
                    'notes' => $data['notes'] ?? null,
                    'processed_by' => $processedById,
                    'processed_at' => now(),
                ]);

                $totalAmount += (float) $schedule->total_amount;
                $loanIds[] = (int) $schedule->loan_id;
                $paidCount++;
            }

            foreach (array_unique($loanIds) as $loanId) {
                $loan = Loan::query()->lockForUpdate()->find($loanId);

                if ($loan && $loan->loanSchedules()->where('status', '!=', 'paid')->count() === 0) {
                    $loan->update(['status' => 'completed']);
                }
            }

            return [
                'paid_count' => $paidCount,
                'already_paid_count' => $alreadyPaidCount,
                'total_amount' => $totalAmount,
            ];
        });
    }
}
