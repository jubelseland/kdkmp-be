<?php

namespace App\Services;

use App\Exceptions\SavingOperationException;
use App\Helpers\NumberGenerator;
use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\User;
use App\Support\PaymentGatewayApiHelper;
use App\Support\SavingPeriodFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class SavingObligationPaymentService
{
    /**
     * @return array{
     *     transactions: list<SavingTransaction>,
     *     obligations: list<SavingObligation>,
     *     saving_accounts: list<SavingAccount>,
     *     gateway_session: ?PaymentGatewaySession,
     *     total_amount: float
     * }
     */
    public function pay(Request $request, Member $member, User $user): array
    {
        $obligationIds = $request->input('obligation_ids', []);
        $transferProofPath = $this->storeTransferProof($request->file('transfer_proof'), $member->id);

        $result = DB::transaction(function () use ($obligationIds, $request, $member, $user, $transferProofPath): array {
            $obligations = $member->savingObligations()
                ->with(['savingType'])
                ->whereIn('id', $obligationIds)
                ->where('cooperative_id', $user->cooperative_id)
                ->where('is_release', true)
                ->lockForUpdate()
                ->get();

            if ($obligations->count() !== count($obligationIds)) {
                throw SavingOperationException::notFound(
                    'Beberapa tagihan wajib tidak ditemukan atau tidak dapat diakses',
                    'saving.obligation_not_found',
                );
            }

            $paidObligations = $obligations->where('status', 'paid');
            if ($paidObligations->count() > 0) {
                $paidPeriods = $paidObligations->map(
                    fn (SavingObligation $obligation): string => SavingPeriodFormatter::format(
                        (int) $obligation->period_year,
                        (int) $obligation->period_month,
                    )
                )->implode(', ');

                throw SavingOperationException::unprocessable(
                    "Tagihan wajib berikut sudah lunas: {$paidPeriods}",
                    'saving.obligation_already_paid',
                );
            }

            $coveredAmounts = SavingTransaction::query()
                ->whereIn('saving_obligation_id', $obligations->pluck('id'))
                ->whereIn('confirmation_status', ['confirmed', 'pending'])
                ->groupBy('saving_obligation_id')
                ->selectRaw('saving_obligation_id, SUM(amount) as total')
                ->pluck('total', 'saving_obligation_id');

            foreach ($obligations as $obligation) {
                $this->assertObligationNotAlreadyCovered($obligation, $coveredAmounts);
            }

            $obligationsBySavingType = $obligations->groupBy('saving_type_id');
            $savingAccountsByType = $this->resolveSavingAccounts($obligationsBySavingType, $member, $user);

            $transactions = [];
            $updatedObligations = [];
            $updatedSavingAccounts = [];

            foreach ($obligationsBySavingType as $savingTypeId => $typeObligations) {
                $savingAccount = $savingAccountsByType[$savingTypeId];
                $balanceBefore = $savingAccount->balance;

                foreach ($typeObligations as $obligation) {
                    $paymentAmount = $obligation->remaining_amount;

                    $transactions[] = SavingTransaction::create([
                        'cooperative_id' => $user->cooperative_id,
                        'saving_account_id' => $savingAccount->id,
                        'saving_obligation_id' => $obligation->id,
                        'reference_number' => NumberGenerator::generateSavingTransactionReferenceNumber((int) $user->cooperative_id),
                        'transaction_type' => NumberGenerator::resolveSavingTransactionType($obligation->savingType->name),
                        'amount' => $paymentAmount,
                        'balance_before' => $balanceBefore,
                        'balance_after' => $balanceBefore,
                        'payment_method_id' => $request->integer('payment_method_id'),
                        'transfer_proof' => $transferProofPath,
                        'confirmation_status' => 'pending',
                        'description' => $request->input('description') ?? 'Pembayaran tagihan wajib',
                        'transaction_date' => now()->toDateString(),
                    ]);

                    $updatedObligations[] = $obligation;
                }

                $updatedSavingAccounts[] = $savingAccount;
            }

            return [
                'transactions' => $transactions,
                'obligations' => $updatedObligations,
                'saving_accounts' => $updatedSavingAccounts,
            ];
        });

        $totalAmount = (float) collect($result['transactions'])->sum('amount');
        $gatewaySession = null;

        try {
            $paymentMethod = PaymentGatewayApiHelper::resolvePaymentMethod($request, (int) $user->cooperative_id);

            if ($paymentMethod->isAutomatic()) {
                if ($result['transactions'] === []) {
                    throw SavingOperationException::unprocessable(
                        'Tidak ada transaksi yang dapat dibayar.',
                        'saving.no_payable_transactions',
                    );
                }

                $primaryTransaction = $result['transactions'][0];
                $siblingIds = collect($result['transactions'])
                    ->pluck('id')
                    ->reject(fn ($id) => $id === $primaryTransaction->id)
                    ->values()
                    ->all();

                $gatewaySession = PaymentGatewayApiHelper::initiateIfAutomatic(
                    $paymentMethod,
                    $primaryTransaction,
                    $member,
                    $totalAmount,
                    $request->input('description') ?? 'Pembayaran tagihan wajib',
                );

                if ($gatewaySession && $siblingIds !== []) {
                    $gatewaySession->update([
                        'request_payload' => array_merge($gatewaySession->request_payload ?? [], [
                            'sibling_payable_ids' => $siblingIds,
                        ]),
                    ]);
                }
            }
        } catch (Throwable $e) {
            SavingTransaction::query()
                ->whereIn('id', collect($result['transactions'])->pluck('id'))
                ->delete();

            throw $e;
        }

        return [
            'transactions' => $result['transactions'],
            'obligations' => $result['obligations'],
            'saving_accounts' => $result['saving_accounts'],
            'gateway_session' => $gatewaySession,
            'total_amount' => $totalAmount,
        ];
    }

    /**
     * @param  Collection<int|string, float|string|null>  $coveredAmounts
     */
    private function assertObligationNotAlreadyCovered(SavingObligation $obligation, Collection $coveredAmounts): void
    {
        $coveredAmount = (float) ($coveredAmounts[$obligation->id] ?? 0);

        if ($coveredAmount >= (float) $obligation->obligated_amount) {
            $period = SavingPeriodFormatter::format((int) $obligation->period_year, (int) $obligation->period_month);

            throw SavingOperationException::unprocessable(
                "Tagihan wajib {$period} sudah memiliki transaksi pembayaran yang mencukupi. Silakan tunggu konfirmasi admin atau hubungi admin jika ada kesalahan.",
                'saving.obligation_already_covered',
            );
        }
    }

    /**
     * @param  Collection<int|string, Collection<int, SavingObligation>>  $obligationsBySavingType
     * @return array<int|string, SavingAccount>
     */
    private function resolveSavingAccounts(Collection $obligationsBySavingType, Member $member, User $user): array
    {
        $savingTypeIds = $obligationsBySavingType->keys()->all();

        $accounts = SavingAccount::query()
            ->where('member_id', $member->id)
            ->where('cooperative_id', $user->cooperative_id)
            ->whereIn('saving_type_id', $savingTypeIds)
            ->get()
            ->keyBy('saving_type_id');

        $savingAccountsByType = [];

        foreach ($savingTypeIds as $savingTypeId) {
            $savingAccount = $accounts->get($savingTypeId);

            if (! $savingAccount) {
                throw SavingOperationException::notFound(
                    'Rekening tabungan tidak ditemukan untuk salah satu jenis tabungan',
                    'saving.account_not_found',
                );
            }

            $savingAccountsByType[$savingTypeId] = $savingAccount;
        }

        return $savingAccountsByType;
    }

    private function storeTransferProof(?UploadedFile $file, int $memberId): ?string
    {
        if (! $file) {
            return null;
        }

        return $file->store('transfer-proofs/'.$memberId, 's3');
    }
}
