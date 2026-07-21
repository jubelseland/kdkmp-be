<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\LoanOperationException;
use App\Models\LoanPayment;
use App\Models\LoanSchedule;
use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Repositories\Contracts\LoanRepositoryInterface;
use App\Support\PaymentGatewayApiHelper;
use Illuminate\Http\Request;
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
    public function store(Request $request, Member $member, int $loanId, array $data): array
    {
        $user = $request->user();
        $loan = $this->loanRepository->findOwnedLoan(
            $loanId,
            (int) $member->id,
            (int) $user->cooperative_id,
            withRelations: true,
        );

        if (! $loan) {
            throw LoanOperationException::notFound('Pinjaman tidak ditemukan', 'loan.not_found');
        }

        if (! in_array($loan->status, ['approved', 'active'], true)) {
            throw LoanOperationException::unprocessable(
                'Pinjaman belum dapat dibayar. Status pinjaman harus approved atau active.',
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

        if ((float) $data['amount'] != (float) $schedule->total_amount) {
            throw LoanOperationException::unprocessable(
                'Jumlah pembayaran harus sesuai dengan total angsuran. Partial payment tidak didukung.',
                'loan.payment_amount_mismatch',
            );
        }

        $result = DB::transaction(function () use ($loan, $schedule, $data, $user) {
            $transferProofPath = null;
            if (($data['transfer_proof'] ?? null) instanceof UploadedFile) {
                $transferProofPath = $data['transfer_proof']->store('loan-payments/'.$loan->id, 's3');
            }

            $payment = LoanPayment::create([
                'cooperative_id' => $user->cooperative_id,
                'reference_number' => $this->generatePaymentNumber(),
                'loan_id' => $loan->id,
                'loan_schedule_id' => $schedule->id,
                'payment_method_id' => $data['payment_method_id'],
                'amount' => $data['amount'],
                'principal_payment' => 0,
                'interest_payment' => 0,
                'late_fee_payment' => 0,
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

        $paymentMethod = PaymentGatewayApiHelper::resolvePaymentMethod($request, (int) $user->cooperative_id);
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

    private function generatePaymentNumber(): string
    {
        $dateString = now()->format('Ymd');
        $randomSuffix = strtoupper(substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 4));

        return "PAY{$dateString}{$randomSuffix}";
    }
}
