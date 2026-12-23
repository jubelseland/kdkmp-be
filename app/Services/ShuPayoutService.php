<?php

namespace App\Services;

use App\Helpers\NumberGenerator;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\ShuDistribution;
use App\Support\AccountCodes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ShuPayoutService
{
    /**
     * Penanda pada deskripsi transaksi simpanan hasil pencairan SHU. Transaksi ini tidak melibatkan
     * kas/bank, jadi dijurnal sendiri (Debit utang SHU anggota, Kredit 2101), bukan sebagai setoran sukarela.
     */
    public const PAYOUT_MARKER = '[SHU_PAYOUT]';

    /**
     * Proses pencairan SHU ke Simpanan Sukarela
     */
    public function payoutToVoluntarySavings(ShuDistribution $distribution): ?SavingTransaction
    {
        try {
            return DB::transaction(function () use ($distribution) {
                // Load relationships
                $distribution->load(['member', 'shuPeriod']);

                $member = $distribution->member;
                $cooperativeId = $distribution->cooperative_id;
                $amount = $distribution->total_amount;

                if (! $member) {
                    throw new \Exception("Member tidak ditemukan untuk distribusi SHU #{$distribution->id}");
                }

                // Cari atau buat rekening Simpanan Sukarela
                $savingAccount = $this->getOrCreateVoluntarySavingAccount($member, $cooperativeId);

                if (! $savingAccount) {
                    throw new \Exception("Gagal mendapatkan atau membuat rekening Simpanan Sukarela untuk anggota {$member->full_name}");
                }

                // Generate reference number
                $referenceNumber = NumberGenerator::generateShuPayoutReference((int) $cooperativeId);

                // Dapatkan payment method untuk pencairan SHU (transaksi internal)
                $paymentMethod = $this->getPaymentMethodForShuPayout($cooperativeId);

                // Simpan balance sebelum transaksi
                $balanceBefore = $savingAccount->balance;
                $balanceAfter = $balanceBefore + $amount;

                // Buat transaksi simpanan sukarela
                $transaction = SavingTransaction::create([
                    'cooperative_id' => $cooperativeId,
                    'saving_account_id' => $savingAccount->id,
                    'processed_by' => Auth::id(),
                    'transaction_type' => 'sukarela',
                    'amount' => $amount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceAfter,
                    'payment_method_id' => $paymentMethod->id,
                    'confirmation_status' => 'confirmed', // Langsung confirmed karena ini pencairan internal
                    'description' => "Pencairan SHU Periode {$distribution->shuPeriod->period_year} - Jasa Modal: Rp ".number_format($distribution->jasa_modal_amount, 0, ',', '.').', Jasa Usaha: Rp '.number_format($distribution->jasa_usaha_amount, 0, ',', '.').' '.self::PAYOUT_MARKER,
                    'reference_number' => $referenceNumber,
                    'transaction_date' => now()->toDateString(),
                ]);

                // Update balance rekening simpanan
                $savingAccount->increment('balance', $amount);
                $savingAccount->increment('total_deposits', $amount);

                $this->createPayoutJournal($transaction, $distribution);

                Log::info("ShuPayoutService: Pencairan SHU berhasil untuk distribusi #{$distribution->id}, transaksi #{$transaction->id}");

                return $transaction;
            });
        } catch (\Throwable $th) {
            Log::error("ShuPayoutService: Gagal mencairkan SHU untuk distribusi #{$distribution->id}", [
                'error' => $th->getMessage(),
                'trace' => $th->getTraceAsString(),
            ]);

            throw $th;
        }
    }

    /**
     * Jurnal pencairan SHU ke simpanan: Debit utang SHU anggota (2117, atau 2114 untuk jurnal lama), Kredit 2101 (simpanan sukarela).
     * Tidak melibatkan kas/bank karena uangnya baru keluar saat anggota menarik simpanan.
     *
     * @throws \RuntimeException
     */
    protected function createPayoutJournal(SavingTransaction $transaction, ShuDistribution $distribution): JournalEntry
    {
        $cooperativeId = (int) $distribution->cooperative_id;
        $shuPayable = AutoJournalService::accountFor(ShuJournalService::payableAccountCodeForPeriod($distribution->shuPeriod), $cooperativeId);
        $savingAccount = AutoJournalService::accountFor(AccountCodes::SIMPANAN_SUKARELA, $cooperativeId);

        if (! $shuPayable || ! $savingAccount) {
            throw new \RuntimeException('Akun utang SHU anggota (2117/2114) atau 2101 (Simpanan Sukarela) belum tersedia di bagan akun, sehingga pencairan SHU tidak dapat dijurnal.');
        }

        $journal = JournalEntry::create([
            'cooperative_id' => $cooperativeId,
            'journal_date' => $transaction->transaction_date,
            'description' => "Pencairan SHU {$distribution->shuPeriod->period_year} ke Simpanan Sukarela",
            'journal_type' => 'auto',
            'reference_type' => SavingTransaction::class,
            'reference_id' => $transaction->id,
            'status' => 'draft',
            'notes' => "Jurnal otomatis pencairan SHU #{$transaction->reference_number}",
        ]);

        JournalEntryDetail::create([
            'journal_entry_id' => $journal->id,
            'chart_of_account_id' => $shuPayable->id,
            'debit_amount' => $transaction->amount,
            'credit_amount' => 0,
            'description' => 'Pencairan SHU anggota',
            'order' => 0,
        ]);

        JournalEntryDetail::create([
            'journal_entry_id' => $journal->id,
            'chart_of_account_id' => $savingAccount->id,
            'debit_amount' => 0,
            'credit_amount' => $transaction->amount,
            'description' => 'Simpanan sukarela dari SHU',
            'order' => 1,
        ]);

        return $journal;
    }

    public function approve(ShuDistribution $distribution, ?int $approvedById = null): ShuDistribution
    {
        $approvedById ??= Auth::id();
        $distribution->refresh();

        if (! $distribution->canBeApproved()) {
            throw new \RuntimeException('Distribusi SHU tidak dapat disetujui pada status saat ini.');
        }

        $distribution->update([
            'status' => 'approved',
            'approved_at' => now(),
            'approved_by' => $approvedById,
        ]);

        return $distribution->refresh();
    }

    /**
     * Cairkan SHU ke simpanan sukarela dan tandai distribusi sebagai paid.
     * Untuk anggota yang sudah keluar, ikut dibuatkan penarikan siap cair agar uangnya tidak tertinggal.
     *
     * @return array{distribution: ShuDistribution, transaction: SavingTransaction}
     */
    public function pay(ShuDistribution $distribution, ?int $paidById = null): array
    {
        $paidById ??= Auth::id();

        return DB::transaction(function () use ($distribution, $paidById): array {
            $distribution = ShuDistribution::query()->lockForUpdate()->findOrFail($distribution->id);

            if (! $distribution->canBePaid()) {
                throw new \RuntimeException('Distribusi SHU tidak dapat dibayar pada status saat ini.');
            }

            $transaction = $this->payoutToVoluntarySavings($distribution);

            if (! $transaction) {
                throw new \RuntimeException('Gagal membuat transaksi pencairan SHU.');
            }

            // Anggota yang sudah keluar tidak bisa menarik sendiri, jadi uangnya disiapkan untuk dicairkan pengurus.
            if ($distribution->member?->membership_status === 'resigned') {
                app(SavingWithdrawalService::class)->createSettlementWithdrawal(
                    $transaction->savingAccount,
                    (float) $transaction->amount,
                    SavingWithdrawal::RESIGNATION_SHU_REASON,
                    $paidById,
                    $distribution->member,
                );
            }

            $distribution->update([
                'status' => 'paid',
                'paid_at' => now(),
                'paid_by' => $paidById,
            ]);

            return [
                'distribution' => $distribution->refresh(),
                'transaction' => $transaction,
            ];
        });
    }

    public function cancel(ShuDistribution $distribution): ShuDistribution
    {
        $distribution->refresh();

        if (! $distribution->canBeCancelled()) {
            throw new \RuntimeException('Distribusi SHU tidak dapat dibatalkan pada status saat ini.');
        }

        $distribution->update([
            'status' => 'cancelled',
        ]);

        return $distribution->refresh();
    }

    /**
     * Dapatkan atau buat rekening Simpanan Sukarela untuk member
     */
    private function getOrCreateVoluntarySavingAccount(Member $member, int $cooperativeId): ?SavingAccount
    {
        // Cari SavingType untuk Simpanan Sukarela
        $savingType = SavingType::where('cooperative_id', $cooperativeId)
            ->where(function ($query) {
                $query->where('name', 'LIKE', '%sukarela%')
                    ->orWhere('name', 'LIKE', '%voluntary%');
            })
            ->where('is_active', true)
            ->first();

        if (! $savingType) {
            Log::error("ShuPayoutService: SavingType untuk Simpanan Sukarela tidak ditemukan untuk cooperative #{$cooperativeId}");

            return null;
        }

        // Cari rekening yang sudah ada
        $savingAccount = SavingAccount::where('member_id', $member->id)
            ->where('cooperative_id', $cooperativeId)
            ->where('saving_type_id', $savingType->id)
            ->first();

        // Jika belum ada, buat rekening baru
        if (! $savingAccount) {
            $member->createSavingAccount($savingType);
            // Reload untuk mendapatkan rekening yang baru dibuat
            $savingAccount = SavingAccount::where('member_id', $member->id)
                ->where('cooperative_id', $cooperativeId)
                ->where('saving_type_id', $savingType->id)
                ->first();
            Log::info("ShuPayoutService: Rekening Simpanan Sukarela baru dibuat untuk member #{$member->id}");
        }

        return $savingAccount;
    }

    /**
     * Dapatkan payment method untuk pencairan SHU (transaksi internal)
     *
     * @throws \Exception
     */
    private function getPaymentMethodForShuPayout(int $cooperativeId): PaymentMethod
    {
        // Cari payment method khusus untuk pencairan SHU atau transaksi internal
        $paymentMethod = PaymentMethod::query()->exceptInternalMethods()->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('name', 'LIKE', '%pencairan shu%')
                    ->orWhere('name', 'LIKE', '%transfer internal%')
                    ->orWhere('name', 'LIKE', '%internal%')
                    ->orWhere('name', 'LIKE', '%shu%');
            })
            ->first();

        // Jika tidak ada, cari payment method dengan type "other" atau "cash"
        if (! $paymentMethod) {
            $paymentMethod = PaymentMethod::query()->exceptInternalMethods()->where('cooperative_id', $cooperativeId)
                ->where('is_active', true)
                ->whereIn('type', ['other', 'cash'])
                ->orderByRaw("CASE WHEN type = 'other' THEN 1 ELSE 2 END")
                ->first();
        }

        // Jika masih tidak ada, ambil payment method aktif pertama
        if (! $paymentMethod) {
            $paymentMethod = PaymentMethod::query()->exceptInternalMethods()->where('cooperative_id', $cooperativeId)
                ->where('is_active', true)
                ->first();
        }

        if (! $paymentMethod) {
            throw new \Exception("Payment method tidak ditemukan untuk cooperative #{$cooperativeId}. Silakan buat payment method terlebih dahulu.");
        }

        return $paymentMethod;
    }
}
