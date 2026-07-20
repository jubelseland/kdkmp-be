<?php

namespace App\Services;

use App\Exceptions\ProgramOperationException;
use App\Helpers\NumberGenerator;
use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\ProgramAccount;
use App\Models\ProgramObligation;
use App\Models\ProgramTransaction;
use App\Models\User;
use App\Support\PaymentGatewayApiHelper;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ProgramDepositService
{
    /**
     * @return array{
     *     transaction: ProgramTransaction,
     *     account: ProgramAccount,
     *     gateway_session: ?PaymentGatewaySession,
     *     amount: float
     * }
     */
    public function createPendingDeposit(
        Request $request,
        Member $member,
        User $user,
        int $accountId,
    ): array {
        $account = ProgramAccount::query()
            ->whereKey($accountId)
            ->where('member_id', $member->id)
            ->where('cooperative_id', $user->cooperative_id)
            ->first();

        if (! $account) {
            throw ProgramOperationException::notFound(
                'Rekening tabungan tidak ditemukan',
                'program.account_not_found',
            );
        }

        try {
            $paymentMethod = PaymentGatewayApiHelper::resolvePaymentMethod($request, (int) $user->cooperative_id);
        } catch (RuntimeException $e) {
            throw ProgramOperationException::notFound(
                $e->getMessage(),
                'program.payment_method_not_found',
            );
        }

        $amount = (float) $request->input('amount');
        $transferProofPath = $this->storeTransferProof($request->file('transfer_proof'), $member->id);

        $transaction = DB::transaction(function () use (
            $request,
            $user,
            $account,
            $paymentMethod,
            $amount,
            $transferProofPath,
        ): ProgramTransaction {
            $lockedAccount = ProgramAccount::query()
                ->whereKey($account->id)
                ->lockForUpdate()
                ->firstOrFail();

            $obligation = ProgramObligation::query()
                ->whereKey($request->integer('program_obligation_id'))
                ->where('program_account_id', $lockedAccount->id)
                ->lockForUpdate()
                ->first();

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

            $coveredAmount = (float) ProgramTransaction::query()
                ->where('program_obligation_id', $obligation->id)
                ->whereIn('confirmation_status', ['pending', 'confirmed'])
                ->sum('amount');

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

            return ProgramTransaction::create([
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
                'description' => $request->input('description') ?? "Pembayaran tagihan {$obligation->period_label}",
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
