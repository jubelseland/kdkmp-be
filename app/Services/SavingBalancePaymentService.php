<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\SavingOperationException;
use App\Helpers\NumberGenerator;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingBalancePayment;
use App\Models\SavingTransaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Membayar belanja (pesanan marketplace atau transaksi POS) dengan saldo simpanan anggota, dan
 * mengembalikannya bila belanja batal. Tidak memeriksa PIN: pemanggil memverifikasinya lebih dulu lewat
 * MemberPaymentPinService::verify() di luar transaksi pembayaran.
 *
 * Transaksi simpanannya memakai PAYMENT_MARKER agar tidak dijurnal sebagai penarikan/setoran kas;
 * jurnal penjualannya sendiri dibuat oleh jurnal pesanan atau POS.
 */
class SavingBalancePaymentService
{
    public const PAYMENT_MARKER = '[SAVING_BALANCE_PAYMENT]';

    public function __construct(private readonly SavingBalanceUsageService $usage) {}

    /**
     * Potong saldo satu rekening anggota untuk membayar belanja. Memegang kunci baris rekening sampai transaksi
     * database pemanggil selesai, jadi panggil di dalam transaksi pembuatan pesanan atau penjualan agar
     * pemotongan ikut batal bila pembuatannya gagal.
     *
     * @throws SavingOperationException
     */
    public function pay(
        Member $member,
        Model $payable,
        PaymentMethod $method,
        int $savingAccountId,
        float $amount,
        string $description,
    ): SavingBalancePayment {
        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw SavingOperationException::unprocessable('Jumlah pembayaran harus lebih dari nol.', 'saving_balance.invalid_amount');
        }

        return DB::transaction(function () use ($member, $payable, $method, $savingAccountId, $amount, $description): SavingBalancePayment {
            if ($this->paymentFor($payable) !== null) {
                throw SavingOperationException::unprocessable('Belanja ini sudah dibayar dengan saldo simpanan.', 'saving_balance.already_paid');
            }

            if (! $method->isSavingBalance()
                || ! $method->is_active
                || (int) $method->cooperative_id !== (int) $member->cooperative_id) {
                throw SavingOperationException::unprocessable('Pembayaran dengan saldo simpanan tidak tersedia.', 'saving_balance.method_unavailable');
            }

            $account = SavingAccount::query()
                ->whereKey($savingAccountId)
                ->where('member_id', $member->id)
                ->where('cooperative_id', $member->cooperative_id)
                ->lockForUpdate()
                ->first();

            if (! $account) {
                throw SavingOperationException::notFound('Rekening simpanan tidak ditemukan.', 'saving_balance.account_not_found');
            }

            $account->load('savingType');

            if ($account->savingType === null || ! $method->allowsSavingType($account->savingType)) {
                throw SavingOperationException::unprocessable('Rekening simpanan ini tidak bisa dipakai untuk membayar.', 'saving_balance.account_not_allowed');
            }

            $usable = $this->usage->usableAmountFor($account);

            if ($amount > $usable) {
                throw SavingOperationException::unprocessable(
                    sprintf('Saldo simpanan yang bisa dipakai Rp %s tidak cukup untuk membayar Rp %s.', $this->rupiah($usable), $this->rupiah($amount)),
                    'saving_balance.insufficient',
                );
            }

            $balanceBefore = round((float) $account->balance, 2);
            $balanceAfter = round($balanceBefore - $amount, 2);

            $account->forceFill([
                'balance' => $balanceAfter,
                'total_withdrawals' => round((float) $account->total_withdrawals + $amount, 2),
            ])->save();

            $transaction = $this->savingTransaction($account, $method, 'penarikan', $amount, $balanceBefore, $balanceAfter, $description);

            return SavingBalancePayment::create([
                'cooperative_id' => $member->cooperative_id,
                'member_id' => $member->id,
                'payable_type' => $payable->getMorphClass(),
                'payable_id' => $payable->getKey(),
                'saving_account_id' => $account->id,
                'payment_method_id' => $method->id,
                'saving_transaction_id' => $transaction->id,
                'amount' => $amount,
            ]);
        });
    }

    /**
     * Kembalikan pembayaran ke rekening asalnya. Aman dipanggil berulang: hanya pemanggilan pertama yang
     * mengembalikan saldo.
     *
     * @return SavingBalancePayment|null Pembayaran yang baru dikembalikan, atau null bila belanja tidak dibayar dengan saldo simpanan atau sudah dikembalikan.
     */
    public function refund(Model $payable, string $description): ?SavingBalancePayment
    {
        return DB::transaction(function () use ($payable, $description): ?SavingBalancePayment {
            $payment = SavingBalancePayment::query()
                ->where('payable_type', $payable->getMorphClass())
                ->where('payable_id', $payable->getKey())
                ->lockForUpdate()
                ->first();

            if (! $payment || $payment->isRefunded()) {
                return null;
            }

            $account = SavingAccount::query()->whereKey($payment->saving_account_id)->lockForUpdate()->firstOrFail();
            $amount = round((float) $payment->amount, 2);
            $balanceBefore = round((float) $account->balance, 2);
            $balanceAfter = round($balanceBefore + $amount, 2);

            $account->forceFill([
                'balance' => $balanceAfter,
                'total_deposits' => round((float) $account->total_deposits + $amount, 2),
            ])->save();

            $transaction = $this->savingTransaction(
                $account,
                PaymentMethod::query()->findOrFail($payment->payment_method_id),
                'sukarela',
                $amount,
                $balanceBefore,
                $balanceAfter,
                $description,
            );

            $payment->forceFill([
                'refund_saving_transaction_id' => $transaction->id,
                'refunded_at' => now(),
            ])->save();

            return $payment;
        });
    }

    /**
     * Belanja yang sudah dikembalikan hidup lagi (pesanan diaktifkan atau transaksi dipulihkan): potong ulang rekening
     * asal. Dipanggil sebelum perubahannya disimpan agar saldo yang sudah terpakai membatalkan pemulihan.
     *
     * @throws SavingOperationException
     */
    public function assertCanReapply(Model $payable): void
    {
        $payment = $this->paymentFor($payable);

        if (! $payment || ! $payment->isRefunded()) {
            return;
        }

        $account = SavingAccount::query()->findOrFail($payment->saving_account_id);
        $usable = $this->usage->usableAmountFor($account);

        if ((float) $payment->amount > $usable) {
            throw SavingOperationException::unprocessable(
                sprintf('Tidak bisa diaktifkan kembali: belanja ini dibayar dengan saldo simpanan dan saldo yang bisa dipakai anggota kini Rp %s, kurang dari Rp %s.', $this->rupiah($usable), $this->rupiah((float) $payment->amount)),
                'saving_balance.insufficient',
            );
        }
    }

    /**
     * Potong ulang pembayaran yang sudah dikembalikan. Aman dipanggil berulang: tidak berbuat apa-apa bila belanja
     * tidak dibayar dengan saldo simpanan atau pembayarannya masih berlaku.
     *
     * @return SavingBalancePayment|null Pembayaran yang baru dipotong ulang.
     *
     * @throws SavingOperationException
     */
    public function reapply(Model $payable, string $description): ?SavingBalancePayment
    {
        return DB::transaction(function () use ($payable, $description): ?SavingBalancePayment {
            $payment = SavingBalancePayment::query()
                ->where('payable_type', $payable->getMorphClass())
                ->where('payable_id', $payable->getKey())
                ->lockForUpdate()
                ->first();

            if (! $payment || ! $payment->isRefunded()) {
                return null;
            }

            $account = SavingAccount::query()->whereKey($payment->saving_account_id)->lockForUpdate()->firstOrFail();
            $amount = round((float) $payment->amount, 2);
            $usable = $this->usage->usableAmountFor($account);

            if ($amount > $usable) {
                throw SavingOperationException::unprocessable(
                    sprintf('Saldo simpanan yang bisa dipakai Rp %s tidak cukup untuk membayar ulang Rp %s.', $this->rupiah($usable), $this->rupiah($amount)),
                    'saving_balance.insufficient',
                );
            }

            $balanceBefore = round((float) $account->balance, 2);
            $balanceAfter = round($balanceBefore - $amount, 2);

            $account->forceFill([
                'balance' => $balanceAfter,
                'total_withdrawals' => round((float) $account->total_withdrawals + $amount, 2),
            ])->save();

            $transaction = $this->savingTransaction(
                $account,
                PaymentMethod::query()->findOrFail($payment->payment_method_id),
                'penarikan',
                $amount,
                $balanceBefore,
                $balanceAfter,
                $description,
            );

            // Transaksi pemotongan dan pengembalian sebelumnya tetap ada di riwayat rekening.
            $payment->forceFill([
                'saving_transaction_id' => $transaction->id,
                'refund_saving_transaction_id' => null,
                'refunded_at' => null,
            ])->save();

            return $payment;
        });
    }

    public function paymentFor(Model $payable): ?SavingBalancePayment
    {
        return SavingBalancePayment::query()
            ->where('payable_type', $payable->getMorphClass())
            ->where('payable_id', $payable->getKey())
            ->first();
    }

    private function savingTransaction(
        SavingAccount $account,
        PaymentMethod $method,
        string $type,
        float $amount,
        float $before,
        float $after,
        string $description,
    ): SavingTransaction {
        return SavingTransaction::create([
            'cooperative_id' => $account->cooperative_id,
            'saving_account_id' => $account->id,
            'processed_by' => null,
            'transaction_type' => $type,
            'amount' => $amount,
            'balance_before' => $before,
            'balance_after' => $after,
            'payment_method_id' => $method->id,
            'confirmation_status' => 'confirmed',
            'description' => $description.' '.self::PAYMENT_MARKER,
            'reference_number' => NumberGenerator::generateSavingTransactionReferenceNumber((int) $account->cooperative_id),
            'transaction_date' => now()->toDateString(),
        ]);
    }

    private function rupiah(float $amount): string
    {
        return number_format($amount, 0, ',', '.');
    }
}
