<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\SavingOperationException;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingWithdrawal;
use Illuminate\Support\Collection;

/**
 * Saldo simpanan anggota yang boleh dipakai untuk membayar, menurut metode pembayaran "Saldo simpanan"
 * yang diaktifkan koperasi. Hanya membaca; pemotongan saldo ada di SavingBalancePaymentService.
 */
class SavingBalanceUsageService
{
    /** Penarikan yang masih menahan saldo; sama dengan `SavingAccount::availableForWithdrawal()`. */
    private const RESERVING_WITHDRAWAL_STATUSES = ['requested', 'approved'];

    /** Metode saldo simpanan aktif milik koperasi (yang tertua bila ada lebih dari satu). */
    public function activeMethod(int $cooperativeId): ?PaymentMethod
    {
        return PaymentMethod::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('type', PaymentMethod::TYPE_SAVING_BALANCE)
            ->where('is_active', true)
            ->whereNotNull('saving_balance_scope')
            ->orderBy('created_at')
            ->orderBy('id')
            ->first();
    }

    /**
     * Pilih rekening yang dipotong untuk belanja senilai $total: yang diminta pembeli, atau satu-satunya
     * yang bisa menutup total. Hanya memeriksa; kunci dan pemotongan ada di SavingBalancePaymentService.
     *
     * @throws SavingOperationException
     */
    public function resolveAccountForPayment(Member $member, PaymentMethod $method, float $total, ?int $requestedAccountId): SavingAccount
    {
        $total = round($total, 2);
        $accounts = $this->usableAccounts($member, $method);

        if ($accounts->isEmpty()) {
            throw SavingOperationException::unprocessable('Anda belum punya simpanan yang bisa dipakai untuk membayar.', 'saving_balance.no_usable_account');
        }

        if ($requestedAccountId !== null) {
            $account = $accounts->firstWhere('id', $requestedAccountId);

            if (! $account) {
                throw SavingOperationException::unprocessable('Rekening simpanan ini tidak bisa dipakai untuk membayar.', 'saving_balance.account_not_allowed');
            }
        } else {
            $candidates = $accounts->filter(fn (SavingAccount $candidate): bool => (float) $candidate->usable_amount >= $total)->values();

            if ($candidates->count() > 1) {
                throw SavingOperationException::unprocessable('Pilih rekening simpanan yang akan dipakai membayar.', 'saving_balance.account_required');
            }

            $account = $candidates->first() ?? $accounts->sortByDesc('usable_amount')->first();
        }

        if ((float) $account->usable_amount < $total) {
            throw SavingOperationException::unprocessable(
                sprintf('Saldo simpanan yang bisa dipakai Rp %s tidak cukup untuk membayar Rp %s.', number_format((float) $account->usable_amount, 0, ',', '.'), number_format($total, 0, ',', '.')),
                'saving_balance.insufficient',
            );
        }

        return $account;
    }

    /**
     * Saldo satu rekening yang bisa dipakai: saldo dikurangi penarikan yang belum dicairkan. Panggil dengan
     * baris rekening yang sedang dikunci agar saldonya tidak berubah di antara pengecekan dan pemotongan.
     */
    public function usableAmountFor(SavingAccount $account): float
    {
        $held = (float) SavingWithdrawal::query()
            ->where('saving_account_id', $account->id)
            ->whereIn('status', self::RESERVING_WITHDRAWAL_STATUSES)
            ->sum('amount');

        return max(0.0, round((float) $account->balance - $held, 2));
    }

    /**
     * Rekening anggota yang lolos aturan metode, masing-masing dengan `reserved_amount` dan `usable_amount`
     * (saldo dikurangi penarikan yang belum dicairkan, tidak pernah negatif).
     *
     * @return Collection<int, SavingAccount>
     */
    public function usableAccounts(Member $member, PaymentMethod $method): Collection
    {
        $accounts = SavingAccount::query()
            ->with('savingType')
            ->where('member_id', $member->id)
            ->where('cooperative_id', $member->cooperative_id)
            ->orderBy('id')
            ->get()
            ->filter(fn (SavingAccount $account): bool => $account->savingType !== null
                && $method->allowsSavingType($account->savingType))
            ->values();

        if ($accounts->isEmpty()) {
            return $accounts;
        }

        $reserved = SavingWithdrawal::query()
            ->whereIn('saving_account_id', $accounts->pluck('id'))
            ->whereIn('status', self::RESERVING_WITHDRAWAL_STATUSES)
            ->selectRaw('saving_account_id, SUM(amount) as reserved')
            ->groupBy('saving_account_id')
            ->pluck('reserved', 'saving_account_id');

        return $accounts->each(function (SavingAccount $account) use ($reserved): void {
            $held = (float) ($reserved[$account->id] ?? 0);

            $account->setAttribute('reserved_amount', $held);
            $account->setAttribute('usable_amount', max(0.0, (float) $account->balance - $held));
        });
    }
}
