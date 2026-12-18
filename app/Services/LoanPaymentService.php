<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\LoanOperationException;
use App\Helpers\NumberGenerator;
use App\Models\LoanPayment;
use App\Models\LoanSchedule;
use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\User;
use App\Repositories\Contracts\LoanRepositoryInterface;
use App\Support\PaymentGatewayApiHelper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class LoanPaymentService
{
    public function __construct(
        private readonly LoanRepositoryInterface $loanRepository,
    ) {}

    /**
     * @param  array{
     *     schedule_id: int,
     *     amount: float|int|string,
     *     payment_method_id: int,
     *     transfer_proof?: UploadedFile|null,
     *     payment_date?: string|null
     * }  $data
     * @return array{
     *     payment: LoanPayment,
     *     schedule: LoanSchedule,
     *     gateway_session: ?PaymentGatewaySession
     * }
     */
    public function store(Member $member, User $user, int $loanId, array $data): array
    {
        $loan = $this->loanRepository->findOwnedLoan(
            $loanId,
            (int) $member->id,
            (int) $user->cooperative_id,
            withRelations: true,
        );

        if (! $loan) {
            throw LoanOperationException::notFound('Pinjaman tidak ditemukan', 'loan.not_found');
        }

        if (! in_array($loan->status, ['approved', 'active', 'defaulted'], true)) {
            throw LoanOperationException::unprocessable(
                'Pinjaman belum dapat dibayar. Status pinjaman harus approved, active, atau defaulted.',
                'loan.cannot_pay',
            );
        }

        $schedule = $this->loanRepository->findSchedule($loanId, (int) $data['schedule_id']);

        if (! $schedule) {
            throw LoanOperationException::notFound(
                'Jadwal angsuran tidak ditemukan untuk pinjaman ini',
                'loan.schedule_not_found',
            );
        }

        if ($schedule->status === 'paid') {
            throw LoanOperationException::unprocessable(
                'Jadwal angsuran ini sudah lunas',
                'loan.schedule_already_paid',
            );
        }

        $result = DB::transaction(function () use ($loan, $schedule, $data, $user) {
            $lockedSchedule = LoanSchedule::query()->lockForUpdate()->find($schedule->id);

            if ($lockedSchedule === null || $lockedSchedule->status === 'paid') {
                throw LoanOperationException::unprocessable(
                    'Jadwal angsuran ini sudah lunas',
                    'loan.schedule_already_paid',
                );
            }

            $hasUnpaidEarlierInstallment = LoanSchedule::query()
                ->where('loan_id', $loan->id)
                ->where('installment_number', '<', $lockedSchedule->installment_number)
                ->where('status', '!=', 'paid')
                ->exists();

            if ($hasUnpaidEarlierInstallment) {
                throw LoanOperationException::unprocessable(
                    'Angsuran sebelumnya harus dilunasi terlebih dahulu',
                    'loan.previous_installment_unpaid',
                );
            }

            $lateFee = (float) $lockedSchedule->penalty_remaining;
            $amountDue = (float) $lockedSchedule->total_amount + $lateFee;

            if ((float) $data['amount'] != $amountDue) {
                throw LoanOperationException::unprocessable(
                    'Jumlah pembayaran harus sesuai dengan total tagihan (angsuran + denda) sebesar Rp '
                        .number_format($amountDue, 0, ',', '.').'. Partial payment tidak didukung.',
                    'loan.payment_amount_mismatch',
                );
            }

            $hasPendingPayment = LoanPayment::query()
                ->where('loan_schedule_id', $lockedSchedule->id)
                ->where('status', 'pending')
                ->exists();

            if ($hasPendingPayment) {
                throw LoanOperationException::unprocessable(
                    'Sudah ada pembayaran untuk angsuran ini yang sedang menunggu konfirmasi',
                    'loan.payment_pending_exists',
                );
            }

            $transferProofPath = null;
            if (($data['transfer_proof'] ?? null) instanceof UploadedFile) {
                $transferProofPath = $data['transfer_proof']->store('loan-payments/'.$loan->id, 's3');
            }

            $payment = LoanPayment::create([
                'cooperative_id' => $user->cooperative_id,
                'reference_number' => NumberGenerator::generateLoanPaymentReference((int) $user->cooperative_id),
                'loan_id' => $loan->id,
                'loan_schedule_id' => $schedule->id,
                'payment_method_id' => $data['payment_method_id'],
                'amount' => $data['amount'],
                'principal_payment' => 0,
                'interest_payment' => 0,
                'late_fee_payment' => $lateFee,
                'transfer_proof' => $transferProofPath,
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'status' => 'pending',
                'notes' => null,
                'processed_by' => null,
                'processed_at' => null,
            ]);

            return [
                'payment' => $payment,
                'schedule' => $schedule->fresh(),
            ];
        });

        $paymentMethod = PaymentGatewayApiHelper::resolvePaymentMethod(
            (int) $data['payment_method_id'],
            (int) $user->cooperative_id,
        );
        $gatewaySession = PaymentGatewayApiHelper::initiateIfAutomatic(
            $paymentMethod,
            $result['payment'],
            $member,
            (float) $data['amount'],
            'Pembayaran cicilan '.$result['payment']->reference_number,
        );

        return [
            'payment' => $result['payment'],
            'schedule' => $result['schedule'],
            'gateway_session' => $gatewaySession,
        ];
    }
}
