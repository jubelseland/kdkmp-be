<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ProgramOperationException;
use App\Helpers\NumberGenerator;
use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\ProgramAccount;
use App\Models\ProgramTransaction;
use App\Models\User;
use App\Repositories\Contracts\ProgramRepositoryInterface;
use App\Support\PaymentGatewayApiHelper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ProgramDepositService
{
    public function __construct(
        private readonly ProgramRepositoryInterface $programRepository,
    ) {}

    /**
     * @param  array{
     *     amount: float|int|string,
     *     payment_method_id: int,
     *     program_obligation_id: int,
     *     description?: string|null,
     *     transfer_proof?: UploadedFile|null
     * }  $data
     * @return array{
     *     transaction: ProgramTransaction,
     *     account: ProgramAccount,
     *     gateway_session: ?PaymentGatewaySession,
     *     amount: float
     * }
     */
    public function createPendingDeposit(
        Member $member,
        User $user,
        int $accountId,
        array $data,
    ): array {
        $account = $this->programRepository->findAccountForMember(
            $accountId,
            (int) $member->id,
            (int) $user->cooperative_id,
            'basic',
        );

        if (! $account) {
            throw ProgramOperationException::notFound(
                'Rekening tabungan tidak ditemukan',
                'program.account_not_found',
            );
        }

        try {
            $paymentMethod = PaymentGatewayApiHelper::resolvePaymentMethod(
                (int) $data['payment_method_id'],
                (int) $user->cooperative_id,
            );
        } catch (RuntimeException $e) {
            throw ProgramOperationException::notFound(
                $e->getMessage(),
                'program.payment_method_not_found',
            );
        }

        $amount = (float) $data['amount'];
        $transferProof = $data['transfer_proof'] ?? null;
        $transferProofPath = $this->storeTransferProof(
            $transferProof instanceof UploadedFile ? $transferProof : null,
            (int) $member->id,
        );
        $obligationId = (int) $data['program_obligation_id'];
        $description = $data['description'] ?? null;

        $transaction = DB::transaction(function () use (
            $user,
            $account,
            $paymentMethod,
            $amount,
            $transferProofPath,
            $obligationId,
            $description,
        ): ProgramTransaction {
            $lockedAccount = $this->programRepository->lockAccountById((int) $account->id);

            $obligation = $this->programRepository->findAccountObligationForUpdate(
                (int) $lockedAccount->id,
                $obligationId,
            );

            if (! $obligation) {
                throw ProgramOperationException::notFound(
                    'Jadwal tagihan tidak ditemukan',
                    'program.obligation_not_found',
                );
            }

            if ($obligation->status === 'paid' || (float) $obligation->remaining_amount <= 0) {
                throw ProgramOperationException::unprocessable(
                    'Tagihan ini sudah lunas dan tidak dapat dibayar lagi',
                    'program.obligation_already_paid',
                );
            }

            $coveredAmount = $this->programRepository->sumCoveredObligationAmount((int) $obligation->id);
            $maxPayable = max(0, (float) $obligation->obligated_amount - $coveredAmount);

            if ($maxPayable <= 0) {
                throw ProgramOperationException::unprocessable(
                    "Tagihan {$obligation->period_label} sudah memiliki transaksi pembayaran yang mencukupi. Silakan tunggu konfirmasi admin atau hubungi admin jika ada kesalahan.",
                    'program.obligation_already_covered',
                );
            }

            if ($amount > $maxPayable) {
                throw ProgramOperationException::unprocessable(
                    'Jumlah pembayaran tidak boleh melebihi sisa tagihan. Maksimal: Rp '.number_format($maxPayable, 0, ',', '.'),
                    'program.amount_exceeds_remaining',
                );
            }

            return $this->programRepository->createTransaction([
                'cooperative_id' => $user->cooperative_id,
                'program_account_id' => $lockedAccount->id,
                'program_obligation_id' => $obligation->id,
                'reference_number' => NumberGenerator::generateProgramTransactionReferenceNumber((int) $user->cooperative_id),
                'transaction_type' => 'deposit',
                'amount' => $amount,
                'balance_before' => $lockedAccount->balance,
                'balance_after' => $lockedAccount->balance,
                'payment_method_id' => $paymentMethod->id,
                'transfer_proof' => $transferProofPath,
                'confirmation_status' => 'pending',
                'description' => $description ?? "Pembayaran tagihan {$obligation->period_label}",
                'transaction_date' => now()->toDateString(),
            ]);
        });

        try {
            $gatewaySession = PaymentGatewayApiHelper::initiateIfAutomatic(
                $paymentMethod,
                $transaction,
                $member,
                $amount,
                $transaction->description,
            );
        } catch (Throwable $e) {
            $transaction->delete();

            throw $e;
        }

        $transaction->load(['paymentMethod', 'programObligation']);

        return [
            'transaction' => $transaction,
            'account' => $account->fresh(),
            'gateway_session' => $gatewaySession,
            'amount' => $amount,
        ];
    }

    private function storeTransferProof(?UploadedFile $file, int $memberId): ?string
    {
        if (! $file) {
            return null;
        }

        return $file->store('program-tabungan/transfer-proofs/'.$memberId, 's3');
    }
}
