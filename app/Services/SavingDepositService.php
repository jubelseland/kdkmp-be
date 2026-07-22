<?php

declare(strict_types=1);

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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

class SavingDepositService
{
    public function __construct(
        private readonly SavingRepositoryInterface $savingRepository,
    ) {}

    /**
     * @param  array{
     *     saving_account_id: int,
     *     amount: float|int|string,
     *     payment_method_id: int,
     *     description?: string|null,
     *     transfer_proof?: UploadedFile|null
     * }  $data
     * @return array{
     *     transaction: SavingTransaction,
     *     saving_account: SavingAccount,
     *     gateway_session: ?PaymentGatewaySession,
     *     amount: float
     * }
     */
    public function createPendingDeposit(Member $member, User $user, array $data): array
    {
        $savingAccount = $this->savingRepository->findAccountByIdAndMember(
            (int) $data['saving_account_id'],
            (int) $member->id,
            (int) $user->cooperative_id,
        );

        if (! $savingAccount) {
            throw SavingOperationException::notFound(
                'Rekening tabungan tidak ditemukan atau tidak dapat diakses',
                'saving.account_not_found',
            );
        }

        $minimumAmount = (float) $savingAccount->savingType->minimum_amount;
        $amount = (float) $data['amount'];

        if ($minimumAmount > 0 && $amount < $minimumAmount) {
            throw SavingOperationException::unprocessable(
                'Jumlah setoran minimal Rp'.$minimumAmount,
                'saving.minimum_amount_not_met',
            );
        }

        $transferProof = $data['transfer_proof'] ?? null;
        $transferProofPath = $this->storeTransferProof(
            $transferProof instanceof UploadedFile ? $transferProof : null,
            (int) $member->id,
        );

        $transaction = DB::transaction(function () use ($data, $user, $savingAccount, $amount, $transferProofPath): SavingTransaction {
            return $this->savingRepository->createDeposit([
                'cooperative_id' => $user->cooperative_id,
                'saving_account_id' => $savingAccount->id,
                'reference_number' => NumberGenerator::generateSavingTransactionReferenceNumber((int) $user->cooperative_id),
                'transaction_type' => NumberGenerator::resolveSavingTransactionType($savingAccount->savingType->name),
                'amount' => $amount,
                'balance_before' => $savingAccount->balance,
                'balance_after' => $savingAccount->balance,
                'payment_method_id' => (int) $data['payment_method_id'],
                'transfer_proof' => $transferProofPath,
                'confirmation_status' => 'pending',
                'description' => $data['description'] ?? 'Setoran tabungan',
                'transaction_date' => now()->toDateString(),
            ]);
        });

        try {
            $paymentMethod = PaymentGatewayApiHelper::resolvePaymentMethod(
                (int) $data['payment_method_id'],
                (int) $user->cooperative_id,
            );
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
