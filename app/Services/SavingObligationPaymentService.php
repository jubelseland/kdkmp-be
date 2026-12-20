<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\SavingOperationException;
use App\Helpers\NumberGenerator;
use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\User;
use App\Support\PaymentGatewayApiHelper;
use App\Support\SavingPeriodFormatter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

class SavingObligationPaymentService
{
    /**
     * @param  array{
     *     obligation_ids: list<int>,
     *     payment_method_id: int,
     *     description?: string|null,
     *     transfer_proof?: UploadedFile|null
     * }  $data
     * @return array{
     *     transactions: list<SavingTransaction>,
     *     obligations: list<SavingObligation>,
     *     saving_accounts: list<SavingAccount>,
     *     gateway_session: ?PaymentGatewaySession,
     *     total_amount: float
     * }
     */
    public function pay(Member $member, User $user, array $data): array
    {
        $obligationIds = array_map('intval', $data['obligation_ids'] ?? []);
        $transferProof = $data['transfer_proof'] ?? null;
        $transferProofPath = $this->storeTransferProof(
            $transferProof instanceof UploadedFile ? $transferProof : null,
            (int) $member->id,
        );
        $paymentMethodId = (int) $data['payment_method_id'];
        $description = $data['description'] ?? 'Pembayaran tagihan wajib';

        $result = DB::transaction(function () use (
            $obligationIds,
            $member,
            $user,
            $transferProofPath,
            $paymentMethodId,
            $description,
        ): array {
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

                    $transactions[] = SavingTransaction::query()->create([
                        'cooperative_id' => $user->cooperative_id,
                        'saving_account_id' => $savingAccount->id,
                        'saving_obligation_id' => $obligation->id,
                        'reference_number' => NumberGenerator::generateSavingTransactionReferenceNumber((int) $user->cooperative_id),
                        'transaction_type' => NumberGenerator::resolveSavingTransactionType($obligation->savingType->name),
                        'amount' => $paymentAmount,
                        'balance_before' => $balanceBefore,
                        'balance_after' => $balanceBefore,
                        'payment_method_id' => $paymentMethodId,
                        'transfer_proof' => $transferProofPath,
                        'confirmation_status' => 'pending',
                        'description' => $description,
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
            $paymentMethod = PaymentGatewayApiHelper::resolvePaymentMethod(
                $paymentMethodId,
                (int) $user->cooperative_id,
            );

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
                    $description,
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
     * Tandai kewajiban lunas dari admin Filament (langsung confirmed + update saldo).
     *
     * @param  Collection<int, SavingObligation>|iterable<SavingObligation>  $obligations
     * @return array{paid_count: int}
     */
    public function markPaidByAdmin(iterable $obligations, ?int $processedById = null): array
    {
        $processedById ??= Auth::id();
        $records = Collection::make($obligations)->values();

        if ($records->isEmpty()) {
            return ['paid_count' => 0];
        }

        $paidRecords = $records->filter(fn (SavingObligation $record): bool => $record->status === 'paid');
        if ($paidRecords->isNotEmpty()) {
            throw SavingOperationException::unprocessable(
                'Tidak bisa menandai kewajiban sebagai lunas karena ada '.$paidRecords->count()
                    .' kewajiban yang sudah lunas. Silakan pilih hanya kewajiban yang belum lunas!',
                'saving.obligation_already_paid',
            );
        }

        $unreleasedRecords = $records->filter(fn (SavingObligation $record): bool => ! $record->is_release);
        if ($unreleasedRecords->isNotEmpty()) {
            throw SavingOperationException::unprocessable(
                'Tidak bisa menandai kewajiban sebagai lunas karena ada '.$unreleasedRecords->count()
                    .' kewajiban yang belum dirilis. Silakan rilis terlebih dahulu!',
                'saving.obligation_not_released',
            );
        }

        $cooperativeIds = $records->pluck('cooperative_id')->unique()->filter();
        $missingPaymentMethod = $cooperativeIds->first(
            fn (int $cooperativeId): bool => ! PaymentMethod::query()
                ->exceptInternalMethods()
                ->where('cooperative_id', $cooperativeId)
                ->where('is_active', true)
                ->exists(),
        );

        if ($missingPaymentMethod !== null) {
            throw SavingOperationException::unprocessable(
                'Belum ada metode pembayaran aktif. Atur metode pembayaran terlebih dahulu.',
                'saving.payment_method_missing',
            );
        }

        return DB::transaction(function () use ($records, $processedById): array {
            $paidCount = 0;

            // Kunci semua tagihan sebelum membaca data lain, supaya pembayaran anggota
            // yang berjalan bersamaan tidak lolos dari pemeriksaan di bawah.
            $lockedRecords = SavingObligation::query()
                ->whereKey($records->pluck('id'))
                ->lockForUpdate()
                ->get()
                ->load(['savingType', 'member']);

            foreach ($lockedRecords as $record) {
                if ($record->status === 'paid') {
                    continue;
                }

                $label = ($record->member?->full_name ?? 'anggota').' periode '
                    .SavingPeriodFormatter::format((int) $record->period_year, (int) $record->period_month);

                $hasPendingPayment = SavingTransaction::query()
                    ->where('saving_obligation_id', $record->id)
                    ->where('confirmation_status', 'pending')
                    ->lockForUpdate()
                    ->exists();

                if ($hasPendingPayment) {
                    throw SavingOperationException::unprocessable(
                        "Tagihan {$label} masih punya pembayaran yang menunggu konfirmasi. Setujui atau tolak transaksinya terlebih dahulu.",
                        'saving.obligation_already_covered',
                    );
                }

                $savingAccount = SavingAccount::query()
                    ->where('member_id', $record->member_id)
                    ->where('saving_type_id', $record->saving_type_id)
                    ->lockForUpdate()
                    ->first();

                if (! $savingAccount) {
                    throw SavingOperationException::unprocessable(
                        "Tagihan {$label} tidak bisa ditandai lunas karena anggota belum punya rekening simpanan jenis ini.",
                        'saving.account_not_found',
                    );
                }

                $amount = (float) $record->remaining_amount;

                $record->update([
                    'status' => 'paid',
                    'paid_off_date' => now(),
                    'paid_amount' => $record->obligated_amount,
                    'remaining_amount' => 0,
                ]);

                if ($amount > 0) {
                    $paymentMethod = PaymentMethod::query()
                        ->exceptInternalMethods()
                        ->where('cooperative_id', $record->cooperative_id)
                        ->where('is_active', true)
                        ->orderBy('created_at')
                        ->firstOrFail();

                    $balanceBefore = (float) $savingAccount->balance;
                    $balanceAfter = $balanceBefore + $amount;
                    $savingTypeName = $record->savingType->name ?? '';

                    SavingTransaction::query()->create([
                        'reference_number' => NumberGenerator::generateSavingTransactionReferenceNumber(
                            (int) $record->cooperative_id,
                        ),
                        'transaction_type' => NumberGenerator::resolveSavingTransactionType($savingTypeName),
                        'transaction_date' => now(),
                        'amount' => $amount,
                        'saving_account_id' => $savingAccount->id,
                        'saving_obligation_id' => $record->id,
                        'payment_method_id' => $paymentMethod->id,
                        'cooperative_id' => $record->cooperative_id,
                        'confirmation_status' => 'confirmed',
                        'balance_before' => $balanceBefore,
                        'balance_after' => $balanceAfter,
                        'processed_by' => $processedById,
                        'description' => 'Pembayaran kewajiban simpanan '.$savingTypeName
                            .' periode '.$record->period_month.'/'.$record->period_year,
                    ]);

                    $savingAccount->update([
                        'balance' => $balanceAfter,
                        'total_deposits' => $savingAccount->total_deposits + $amount,
                    ]);
                }

                $paidCount++;
            }

            return ['paid_count' => $paidCount];
        });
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
