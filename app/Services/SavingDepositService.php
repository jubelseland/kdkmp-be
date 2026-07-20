<?php

namespace App\Services;

use App\Exceptions\SavingOperationException;
use App\Helpers\NumberGenerator;
use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\User;
use App\Repositories\Contracts\SavingRepositoryInterface;
use App\Support\PaymentGatewayApiHelper;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

class SavingDepositService
{
    public function __construct(
        private readonly SavingRepositoryInterface $savingRepository,
    ) {}

    /**
     * @return array{
     *     transaction: SavingTransaction,
     *     saving_account: SavingAccount,
     *     gateway_session: ?PaymentGatewaySession,
     *     amount: float
     * }
     */
    public function createPendingDeposit(
        Request $request,
        Member $member,
        User $user,
    ): array {
        $savingAccount = $member->savingAccounts()
            ->with('savingType')
            ->where('id', $request->integer('saving_account_id'))
            ->where('cooperative_id', $user->cooperative_id)
            ->first();

        if (! $savingAccount) {
            throw SavingOperationException::notFound(
                'Rekening tabungan tidak ditemukan atau tidak dapat diakses',
                'saving.account_not_found',
            );
        }

        $minimumAmount = (float) $savingAccount->savingType->minimum_amount;
        $amount = (float) $request->input('amount');

        if ($minimumAmount > 0 && $amount < $minimumAmount) {
            throw SavingOperationException::unprocessable(
                'Jumlah setoran minimal Rp'.$minimumAmount,
                'saving.minimum_amount_not_met',
            );
        }

        $transferProofPath = $this->storeTransferProof($request->file('transfer_proof'), $member->id);

        $transaction = DB::transaction(function () use ($request, $user, $savingAccount, $amount, $transferProofPath): SavingTransaction {
            return $this->savingRepository->createDeposit([
                'cooperative_id' => $user->cooperative_id,
                'saving_account_id' => $savingAccount->id,
                'reference_number' => NumberGenerator::generateSavingTransactionReferenceNumber((int) $user->cooperative_id),
                'transaction_type' => NumberGenerator::resolveSavingTransactionType($savingAccount->savingType->name),
                'amount' => $amount,
                'balance_before' => $savingAccount->balance,
                'balance_after' => $savingAccount->balance,
                'payment_method_id' => $request->integer('payment_method_id'),
                'transfer_proof' => $transferProofPath,
                'confirmation_status' => 'pending',
                'description' => $request->input('description') ?? 'Setoran tabungan',
                'transaction_date' => now()->toDateString(),
            ]);
        });

        try {
            $paymentMethod = PaymentGatewayApiHelper::resolvePaymentMethod($request, (int) $user->cooperative_id);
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

        $transaction->load(['savingAccount.savingType', 'paymentMethod']);

        return [
            'transaction' => $transaction,
            'saving_account' => $savingAccount,
            'gateway_session' => $gatewaySession,
            'amount' => $amount,
        ];
    }

    private function storeTransferProof(?UploadedFile $file, int $memberId): ?string
    {
        if (! $file) {
            return null;
        }

        return $file->store('transfer-proofs/'.$memberId, 's3');
    }
}
