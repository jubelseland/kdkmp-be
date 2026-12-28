<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\MemberResignationOperationException;
use App\Helpers\NumberGenerator;
use App\Models\ChartOfAccount;
use App\Models\Member;
use App\Models\MemberCreditLimitChange;
use App\Models\MemberReceivable;
use App\Models\MemberReceivableAllocation;
use App\Models\MemberReceivablePayment;
use App\Models\PaymentMethod;
use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;
use App\Support\SafePermission;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Belanja kredit anggota (fase 1): limit, tagihan dari kasir, pelunasan, retur, dan hapus buku.
 *
 * Semua perubahan saldo piutang anggota dilakukan dengan mengunci baris anggota (lockForUpdate) di dalam
 * transaksi database, sehingga dua kasir yang menjual bersamaan kepada anggota yang sama tidak bisa
 * melampaui limit, dan pembayaran ganda tidak tercatat dua kali.
 *
 * Pesan RuntimeException ditulis untuk ditampilkan ke kasir atau pengurus.
 */
class MemberCreditService
{
    public const PERMISSION_SELL = 'SellOnCredit:MemberCredit';

    public const PERMISSION_APPROVE_OVER_LIMIT = 'ApproveOverLimit:MemberCredit';

    public const PERMISSION_MANAGE_LIMIT = 'ManageLimit:MemberCredit';

    public const PERMISSION_RECEIVE_PAYMENT = 'ReceivePayment:MemberCredit';

    public const PERMISSION_CANCEL_PAYMENT = 'CancelPayment:MemberCredit';

    public const PERMISSION_WRITE_OFF = 'WriteOff:MemberCredit';

    public const PERMISSION_VIEW_REPORT = 'ViewReport:MemberCredit';

    public function __construct(
        private readonly MemberCreditJournalService $journals,
        private readonly SavingBalanceUsageService $savingUsage,
    ) {}

    /**
     * Ringkasan kredit anggota untuk ditampilkan di kasir.
     *
     * @return array{limit: float, used: float, available: float, next_due_date: string|null, has_overdue: bool, eligible: bool, reason: string|null}
     */
    public function summary(Member $member): array
    {
        $limit = round((float) $member->credit_limit, 2);
        $used = $this->outstandingTotal((int) $member->id);
        $hasOverdue = MemberReceivable::query()->where('member_id', $member->id)->overdue()->exists();

        $reason = match (true) {
            $member->membership_status !== 'active' => 'Anggota tidak aktif.',
            $limit <= 0 => 'Anggota belum punya limit kredit.',
            $hasOverdue => 'Anggota punya tagihan yang lewat jatuh tempo.',
            default => null,
        };

        return [
            'limit' => $limit,
            'used' => $used,
            'available' => round(max(0, $limit - $used), 2),
            'next_due_date' => $this->dueDateFor(now())->toDateString(),
            'has_overdue' => $hasOverdue,
            'eligible' => $reason === null,
            'reason' => $reason,
        ];
    }

    /** Total sisa tagihan terbuka anggota. */
    public function outstandingTotal(int $memberId): float
    {
        return round((float) MemberReceivable::query()
            ->where('member_id', $memberId)
            ->open()
            ->sum('outstanding_amount'), 2);
    }

    /** Total transfer pelunasan yang belum dikonfirmasi. */
    private function pendingTransferTotal(int $memberId): float
    {
        return round((float) MemberReceivablePayment::query()
            ->where('member_id', $memberId)
            ->where('direction', MemberReceivablePayment::DIRECTION_PAYMENT)
            ->where('status', MemberReceivablePayment::STATUS_PENDING)
            ->sum('amount'), 2);
    }

    /**
     * Jatuh tempo tagihan bulanan (keputusan A3): tanggal tetap di bulan berikutnya.
     * Tanggal di atas jumlah hari bulan itu jatuh di hari terakhir bulan.
     */
    public function dueDateFor(CarbonInterface $transactionDate): CarbonImmutable
    {
        $day = max(1, min(31, (int) config('pos.member_credit.due_day', 20)));
        $nextMonth = CarbonImmutable::instance($transactionDate)->startOfMonth()->addMonthNoOverflow();

        return $nextMonth->setDay(min($day, $nextMonth->daysInMonth));
    }

    /**
     * Catat tagihan untuk belanja kredit. Wajib dipanggil di dalam transaksi database yang sama dengan
     * pembuatan transaksi POS, agar penjualan dibatalkan bila limit tidak cukup.
     *
     * @param  string|null  $overLimitReason  Diisi bila pengurus menyetujui penjualan melewati limit.
     */
    public function recordCreditSale(PosTransaction $transaction, User $actor, ?string $overLimitReason = null): MemberReceivable
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('Belanja kredit harus dicatat di dalam transaksi database.');
        }

        if (! $transaction->member_id) {
            throw new RuntimeException('Belanja kredit hanya untuk anggota. Pilih anggota terlebih dahulu.');
        }

        $member = $this->lockMember((int) $transaction->member_id, (int) $transaction->cooperative_id);
        $summary = $this->summary($member);

        if (! $summary['eligible']) {
            throw new RuntimeException('Kredit ditolak: '.$summary['reason']);
        }

        $amount = round((float) $transaction->total_amount, 2);

        if ($amount <= 0) {
            throw new RuntimeException('Total belanja kredit harus lebih dari nol.');
        }

        $overLimitReason = filled($overLimitReason) ? trim((string) $overLimitReason) : null;
        $exceedsLimit = $amount > $summary['available'];

        if ($exceedsLimit) {
            if ($overLimitReason === null) {
                throw new RuntimeException(sprintf(
                    'Kredit ditolak: belanja Rp %s melewati sisa limit Rp %s.',
                    $this->rupiah($amount),
                    $this->rupiah($summary['available']),
                ));
            }

            if (! SafePermission::userCanAny($actor, [self::PERMISSION_APPROVE_OVER_LIMIT])) {
                throw new RuntimeException('Belanja melewati sisa limit. Minta pengurus toko menyetujui penjualan ini.');
            }
        }

        $date = CarbonImmutable::parse($transaction->transaction_date ?? now());

        return MemberReceivable::create([
            'cooperative_id' => $transaction->cooperative_id,
            'store_id' => $transaction->store_id,
            'member_id' => $member->id,
            'pos_transaction_id' => $transaction->id,
            'transaction_date' => $date->toDateString(),
            'due_date' => $this->dueDateFor($date)->toDateString(),
            'amount' => $amount,
            'paid_amount' => 0,
            'outstanding_amount' => $amount,
            'status' => MemberReceivable::STATUS_OPEN,
            'over_limit_approved_by' => $exceedsLimit ? $actor->id : null,
            'over_limit_reason' => $exceedsLimit ? $overLimitReason : null,
        ]);
    }

    /**
     * Tagihan untuk struk pengganti retur sebagian. Limit tidak diperiksa lagi karena anggota tidak berbelanja baru;
     * jatuh tempo dan persetujuan melewati limit mengikuti tagihan struk asalnya. Panggil sebelum struk asal diretur,
     * supaya pembayaran yang sudah masuk pindah ke tagihan ini.
     */
    public function recordReplacementSale(PosTransaction $replacement, PosTransaction $original): ?MemberReceivable
    {
        $this->lockMember((int) $original->member_id, (int) $original->cooperative_id);
        $previous = MemberReceivable::query()->where('pos_transaction_id', $original->id)->lockForUpdate()->first();
        $amount = round((float) $replacement->total_amount, 2);

        if (! $previous || $amount <= 0) {
            return null;
        }

        return MemberReceivable::create([
            ...$previous->only(['cooperative_id', 'store_id', 'member_id', 'over_limit_approved_by', 'over_limit_reason']),
            'pos_transaction_id' => $replacement->id,
            'transaction_date' => $previous->transaction_date->toDateString(),
            'due_date' => $previous->due_date->toDateString(),
            'amount' => $amount,
            'paid_amount' => 0,
            'outstanding_amount' => $amount,
            'status' => MemberReceivable::STATUS_OPEN,
        ]);
    }

    /**
     * Terima pelunasan. Tunai langsung mengurangi tagihan (tertua dulu); transfer menunggu konfirmasi.
     * Kunci idempoten membuat kiriman ganda (klik dua kali, jaringan ulang) hanya tercatat sekali.
     */
    public function receivePayment(
        Member $member,
        float $amount,
        string $method,
        User $actor,
        ?string $idempotencyKey = null,
        ?string $reference = null,
        ?string $notes = null,
        ?PosShift $shift = null,
    ): MemberReceivablePayment {
        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw new RuntimeException('Jumlah bayar harus lebih dari nol.');
        }

        if ($method === MemberReceivablePayment::METHOD_PAYROLL_DEDUCTION) {
            throw new RuntimeException('Pelunasan lewat potong gaji sudah tidak tersedia.');
        }

        if (! array_key_exists($method, MemberReceivablePayment::selectableMethodLabels())) {
            throw new RuntimeException('Metode pelunasan tidak dikenal.');
        }

        // Pengguna koperasi hanya boleh mengurus anggota koperasinya sendiri (super admin lewat panel tenant).
        if ($actor->cooperative_id && (int) $member->cooperative_id !== (int) $actor->cooperative_id) {
            throw new RuntimeException('Anggota bukan anggota koperasi Anda.');
        }

        $idempotencyKey = filled($idempotencyKey) ? substr(trim((string) $idempotencyKey), 0, 64) : null;

        $payment = DB::transaction(function () use ($member, $amount, $method, $actor, $idempotencyKey, $reference, $notes, $shift): MemberReceivablePayment {
            $member = $this->lockMember((int) $member->id, (int) $member->cooperative_id);

            if ($idempotencyKey !== null) {
                $existing = MemberReceivablePayment::query()
                    ->where('cooperative_id', $member->cooperative_id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing) {
                    if ((int) $existing->member_id !== (int) $member->id || abs((float) $existing->amount - $amount) >= 0.01) {
                        throw new RuntimeException('Kode pembayaran ini sudah dipakai untuk pembayaran lain.');
                    }

                    $existing->wasRecentlyCreated = false;

                    return $existing;
                }
            }

            $pendingTransfers = $this->pendingTransferTotal((int) $member->id);
            $payable = round($this->outstandingTotal((int) $member->id) - $pendingTransfers, 2);

            if ($payable <= 0) {
                throw new RuntimeException('Anggota tidak punya sisa tagihan yang perlu dibayar.');
            }

            if ($amount > $payable) {
                throw new RuntimeException('Jumlah bayar Rp '.$this->rupiah($amount).' melebihi sisa tagihan Rp '.$this->rupiah($payable).'.');
            }

            $isCash = $method === MemberReceivablePayment::METHOD_CASH;
            $isSaving = $method === MemberReceivablePayment::METHOD_SAVING_DEDUCTION;
            // Tunai dan potong simpanan langsung berlaku; transfer menunggu konfirmasi.
            $immediate = $isCash || $isSaving;

            $savingTransaction = $isSaving
                ? $this->deductVoluntarySavings($member, $amount, $actor)
                : null;

            $payment = MemberReceivablePayment::create([
                'cooperative_id' => $member->cooperative_id,
                'member_id' => $member->id,
                'payment_number' => $this->paymentNumber((int) $member->cooperative_id),
                'direction' => MemberReceivablePayment::DIRECTION_PAYMENT,
                'method' => $method,
                'amount' => $amount,
                'status' => $immediate ? MemberReceivablePayment::STATUS_CONFIRMED : MemberReceivablePayment::STATUS_PENDING,
                'reference' => filled($reference) ? trim((string) $reference) : null,
                'notes' => filled($notes) ? trim((string) $notes) : null,
                'idempotency_key' => $idempotencyKey,
                // Uang tunai masuk laci shift kasir yang sedang terbuka.
                'pos_shift_id' => $isCash ? $shift?->id : null,
                'saving_transaction_id' => $savingTransaction?->id,
                'received_by' => $actor->id,
                'paid_at' => now(),
                'confirmed_at' => $immediate ? now() : null,
                'confirmed_by' => $immediate ? $actor->id : null,
            ]);

            if ($immediate) {
                $this->allocate($payment);
            }

            return $payment;
        });

        if ($payment->wasRecentlyCreated && $payment->status === MemberReceivablePayment::STATUS_CONFIRMED) {
            $this->journals->recordPayment($payment);
        }

        return $payment;
    }

    /** Konfirmasi transfer yang sudah masuk rekening koperasi; baru saat ini sisa tagihan berkurang. */
    public function confirmPayment(MemberReceivablePayment $payment, User $actor): MemberReceivablePayment
    {
        $payment = DB::transaction(function () use ($payment, $actor): MemberReceivablePayment {
            $this->lockMember((int) $payment->member_id, (int) $payment->cooperative_id);
            $locked = MemberReceivablePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === MemberReceivablePayment::STATUS_CONFIRMED) {
                return $locked;
            }

            if ($locked->status !== MemberReceivablePayment::STATUS_PENDING) {
                throw new RuntimeException('Hanya pembayaran yang menunggu konfirmasi yang bisa dikonfirmasi.');
            }

            if ((float) $locked->amount > $this->outstandingTotal((int) $locked->member_id) + 0.009) {
                throw new RuntimeException('Jumlah transfer melebihi sisa tagihan anggota saat ini. Batalkan lalu catat ulang dengan jumlah yang benar.');
            }

            $locked->forceFill([
                'status' => MemberReceivablePayment::STATUS_CONFIRMED,
                'confirmed_at' => now(),
                'confirmed_by' => $actor->id,
            ])->save();

            $this->allocate($locked);

            return $locked;
        });

        $this->journals->recordPayment($payment);

        return $payment;
    }

    /**
     * Batalkan pembayaran salah input. Sisa tagihan kembali, jejak pembayaran tetap tersimpan.
     */
    public function cancelPayment(MemberReceivablePayment $payment, User $actor, string $reason): MemberReceivablePayment
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new RuntimeException('Alasan pembatalan wajib diisi.');
        }

        $wasConfirmed = false;

        $payment = DB::transaction(function () use ($payment, $actor, $reason, &$wasConfirmed): MemberReceivablePayment {
            $this->lockMember((int) $payment->member_id, (int) $payment->cooperative_id);
            $locked = MemberReceivablePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === MemberReceivablePayment::STATUS_CANCELLED) {
                return $locked;
            }

            if ($locked->isRefund()) {
                throw new RuntimeException('Pengembalian kelebihan bayar tidak bisa dibatalkan dari sini.');
            }

            $wasConfirmed = $locked->status === MemberReceivablePayment::STATUS_CONFIRMED;

            if ($wasConfirmed) {
                $allocations = $locked->allocations()->active()->lockForUpdate()->get();

                // Bagian pembayaran yang sudah dikembalikan karena retur tidak bisa dibatalkan otomatis.
                if (abs((float) $allocations->sum('amount') - (float) $locked->amount) >= 0.01) {
                    throw new RuntimeException('Sebagian pembayaran ini sudah dikembalikan karena retur. Koreksi lewat jurnal manual bendahara.');
                }

                // Sisa tagihannya sudah dibukukan sebagai kerugian; membatalkan pembayaran membuat uangnya tidak tertagih.
                if (MemberReceivable::query()
                    ->whereKey($allocations->pluck('member_receivable_id'))
                    ->where('status', MemberReceivable::STATUS_WRITTEN_OFF)
                    ->exists()) {
                    throw new RuntimeException('Pembayaran ini dipakai untuk tagihan yang sudah dihapus buku, jadi tidak bisa dibatalkan. Koreksi lewat jurnal manual bendahara.');
                }

                foreach ($allocations as $allocation) {
                    $this->releaseAllocation($allocation);
                }
            }

            // Potong simpanan dibatalkan: saldo Simpanan Sukarela anggota dikembalikan.
            if ($wasConfirmed && $locked->isSavingDeduction() && $locked->savingTransaction) {
                $this->creditBackToSavings(
                    (int) $locked->savingTransaction->saving_account_id,
                    (float) $locked->amount,
                    $actor,
                    "Pembatalan potong simpanan {$locked->payment_number}",
                );
            }

            $locked->forceFill([
                'status' => MemberReceivablePayment::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'cancel_reason' => $reason,
            ])->save();

            return $locked;
        });

        if ($wasConfirmed) {
            $this->journals->reversePayment($payment);
        }

        return $payment;
    }

    /**
     * Retur, batal, atau hapus belanja kredit: tagihan dibatalkan. Pembayaran yang sudah masuk ke tagihan
     * ini dipakai untuk tagihan terbuka lain (tertua dulu); sisanya dikembalikan tunai ke anggota.
     */
    public function handleSaleReversed(PosTransaction $transaction, ?User $actor = null, ?string $reason = null): ?MemberReceivable
    {
        $refunds = [];

        $receivable = DB::transaction(function () use ($transaction, $actor, $reason, &$refunds): ?MemberReceivable {
            $receivable = MemberReceivable::query()->where('pos_transaction_id', $transaction->id)->first();

            if (! $receivable) {
                return null;
            }

            $this->lockMember((int) $receivable->member_id, (int) $receivable->cooperative_id);
            $receivable = MemberReceivable::query()->whereKey($receivable->id)->lockForUpdate()->firstOrFail();

            if (in_array($receivable->status, [MemberReceivable::STATUS_CANCELLED, MemberReceivable::STATUS_WRITTEN_OFF], true)) {
                return $receivable;
            }

            $allocations = $receivable->allocations()->active()->with('payment')->lockForUpdate()->get();
            $freedByPayment = [];

            foreach ($allocations as $allocation) {
                $allocation->forceFill(['released_at' => now()])->save();
                $freedByPayment[$allocation->member_receivable_payment_id] = ($freedByPayment[$allocation->member_receivable_payment_id] ?? 0) + (float) $allocation->amount;
            }

            $receivable->forceFill([
                'status' => MemberReceivable::STATUS_CANCELLED,
                'outstanding_amount' => 0,
                'paid_amount' => 0,
                'cancelled_at' => now(),
                'cancelled_by' => $actor?->id,
                'cancel_reason' => $reason ?? 'Belanja kredit diretur',
            ])->save();

            foreach ($freedByPayment as $paymentId => $freed) {
                $payment = MemberReceivablePayment::query()->with('savingTransaction')->findOrFail($paymentId);
                $leftover = round($this->allocate($payment, round($freed, 2)), 2);

                if ($leftover <= 0) {
                    continue;
                }

                // Kelebihan bayar dikembalikan ke asalnya: potong simpanan kembali ke Simpanan Sukarela,
                // lainnya dikembalikan tunai dari laci shift tempat retur diproses.
                $toSavings = $payment->isSavingDeduction() && $payment->savingTransaction;
                $note = 'Kelebihan bayar dikembalikan karena retur '.$transaction->transaction_number;
                $savingTransaction = $toSavings
                    ? $this->creditBackToSavings((int) $payment->savingTransaction->saving_account_id, $leftover, $actor, $note)
                    : null;

                $refunds[] = MemberReceivablePayment::create([
                    'cooperative_id' => $receivable->cooperative_id,
                    'member_id' => $receivable->member_id,
                    'payment_number' => $this->paymentNumber((int) $receivable->cooperative_id),
                    'direction' => MemberReceivablePayment::DIRECTION_REFUND,
                    'method' => $toSavings ? MemberReceivablePayment::METHOD_SAVING_DEDUCTION : MemberReceivablePayment::METHOD_CASH,
                    'amount' => $leftover,
                    'status' => MemberReceivablePayment::STATUS_CONFIRMED,
                    'notes' => $note,
                    'pos_shift_id' => $toSavings ? null : $transaction->refund_shift_id,
                    'source_receivable_id' => $receivable->id,
                    'saving_transaction_id' => $savingTransaction?->id,
                    'received_by' => $actor?->id,
                    'paid_at' => now(),
                    'confirmed_at' => now(),
                    'confirmed_by' => $actor?->id,
                ]);
            }

            return $receivable;
        });

        foreach ($refunds as $refund) {
            $this->journals->recordRefund($refund);
        }

        return $receivable;
    }

    /**
     * Dipanggil sebelum transaksi kredit diaktifkan kembali: tanpa anggotanya, tagihan tidak bisa dibuka lagi dan
     * transaksinya akan hidup tanpa piutang.
     */
    public function assertCanReopen(PosTransaction $transaction): void
    {
        $receivable = MemberReceivable::query()
            ->where('pos_transaction_id', $transaction->id)
            ->where('status', MemberReceivable::STATUS_CANCELLED)
            ->first();

        if ($receivable && ! Member::query()->whereKey($receivable->member_id)->exists()) {
            throw new RuntimeException("Transaksi kredit {$transaction->transaction_number} tidak bisa diaktifkan kembali karena anggotanya sudah dihapus. Pulihkan anggotanya terlebih dahulu.");
        }
    }

    /**
     * Transaksi kredit yang dihapus lalu dipulihkan: tagihannya aktif kembali sebesar total belanja.
     * Pembayaran lamanya sudah dipakai ulang atau dikembalikan saat tagihan dibatalkan.
     */
    public function reopenAfterRestore(PosTransaction $transaction): ?MemberReceivable
    {
        return DB::transaction(function () use ($transaction): ?MemberReceivable {
            $receivable = MemberReceivable::query()->where('pos_transaction_id', $transaction->id)->first();

            if (! $receivable || $receivable->status !== MemberReceivable::STATUS_CANCELLED) {
                return $receivable;
            }

            $this->lockMember((int) $receivable->member_id, (int) $receivable->cooperative_id);

            $receivable->forceFill([
                'status' => MemberReceivable::STATUS_OPEN,
                'paid_amount' => 0,
                'outstanding_amount' => $receivable->amount,
                'paid_at' => null,
                'cancelled_at' => null,
                'cancelled_by' => null,
                'cancel_reason' => null,
            ])->save();

            return $receivable;
        });
    }

    /** Hapus buku piutang macet; hanya bendahara dengan keputusan pengurus. */
    public function writeOff(MemberReceivable $receivable, User $actor, string $reason, string $decisionRef, int $expenseAccountId): MemberReceivable
    {
        $reason = trim($reason);
        $decisionRef = trim($decisionRef);

        if ($reason === '' || $decisionRef === '') {
            throw new RuntimeException('Alasan dan nomor keputusan pengurus wajib diisi.');
        }

        $account = ChartOfAccount::query()
            ->forCooperative((int) $receivable->cooperative_id)
            ->where('account_type', 'expense')
            ->find($expenseAccountId);

        if (! $account) {
            throw new RuntimeException('Akun beban piutang tak tertagih tidak ditemukan.');
        }

        $receivable = DB::transaction(function () use ($receivable, $actor, $reason, $decisionRef, $account): MemberReceivable {
            $this->lockMember((int) $receivable->member_id, (int) $receivable->cooperative_id);
            $locked = MemberReceivable::query()->whereKey($receivable->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen() || (float) $locked->outstanding_amount <= 0) {
                throw new RuntimeException('Hanya tagihan terbuka yang masih bersisa yang bisa dihapus buku.');
            }

            // Uang transfernya mungkin sudah masuk; setelah hapus buku transfer itu tidak bisa dikonfirmasi lagi.
            $pendingTransfers = $this->pendingTransferTotal((int) $locked->member_id);
            $otherOutstanding = $this->outstandingTotal((int) $locked->member_id) - (float) $locked->outstanding_amount;

            if ($pendingTransfers > round($otherOutstanding, 2)) {
                throw new RuntimeException('Masih ada transfer Rp '.$this->rupiah($pendingTransfers).' dari anggota ini yang menunggu konfirmasi. Konfirmasi atau batalkan dulu sebelum hapus buku.');
            }

            $locked->forceFill([
                'status' => MemberReceivable::STATUS_WRITTEN_OFF,
                'written_off_at' => now(),
                'written_off_by' => $actor->id,
                'write_off_reason' => $reason,
                'write_off_decision_ref' => $decisionRef,
                'write_off_account_id' => $account->id,
            ])->save();

            return $locked;
        });

        $this->journals->recordWriteOff($receivable);

        return $receivable;
    }

    /** Ubah limit satu anggota; setiap perubahan dicatat dengan pengubah dan alasannya. */
    public function setLimit(Member $member, float $newLimit, User $actor, ?string $reason = null): Member
    {
        $newLimit = round($newLimit, 2);

        if ($newLimit < 0) {
            throw new RuntimeException('Limit tidak boleh minus.');
        }

        return DB::transaction(function () use ($member, $newLimit, $actor, $reason): Member {
            $locked = $this->lockMember((int) $member->id, (int) $member->cooperative_id);
            $oldLimit = round((float) $locked->credit_limit, 2);

            if (abs($oldLimit - $newLimit) < 0.01) {
                return $locked;
            }

            $locked->forceFill([
                'credit_limit' => $newLimit,
                'credit_limit_updated_by' => $actor->id,
                'credit_limit_updated_at' => now(),
            ])->save();

            MemberCreditLimitChange::create([
                'cooperative_id' => $locked->cooperative_id,
                'member_id' => $locked->id,
                'old_limit' => $oldLimit,
                'new_limit' => $newLimit,
                'reason' => filled($reason) ? trim((string) $reason) : null,
                'changed_by' => $actor->id,
            ]);

            return $locked;
        });
    }

    /**
     * Gambaran pelunasan lewat Simpanan Sukarela: ada tidaknya rekening, saldonya, dan bagian yang bisa
     * dipakai. Saldo boleh dipakai sampai habis, kecuali yang ditahan untuk penarikan yang belum dicairkan.
     *
     * @return array{has_account: bool, balance: float, usable: float}
     */
    public function savingsDeductionInfo(Member $member): array
    {
        $account = $this->voluntarySavingAccount($member);

        return [
            'has_account' => $account !== null,
            'balance' => round((float) ($account?->balance ?? 0), 2),
            'usable' => $account ? $this->savingUsage->usableAmountFor($account) : 0.0,
        ];
    }

    /**
     * Pratinjau pelunasan sebelum disimpan: berapa yang bisa dibayar, tagihan mana yang terlunasi (tertua dulu),
     * dan sisa piutang serta saldo simpanan sesudahnya. Hanya membaca, tidak mengubah apa pun.
     *
     * @return array{
     *     outstanding: float, pending_transfers: float, payable: float,
     *     has_savings_account: bool, savings_balance: float, savings_held: float, max_amount: float,
     *     lines: list<array{receivable_id: int, transaction_number: string|null, transaction_date: string, due_date: string, overdue: bool, outstanding: float, applied: float, remaining: float}>,
     *     amount: float, applied_total: float, remaining_debt: float, savings_after: float|null, error: string|null
     * }
     */
    public function previewPayment(Member $member, float $amount, string $method): array
    {
        $amount = round(max(0, $amount), 2);
        $receivables = MemberReceivable::query()
            ->where('member_id', $member->id)
            ->where('cooperative_id', $member->cooperative_id)
            ->open()
            ->with('posTransaction:id,transaction_number')
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        $outstanding = round((float) $receivables->sum('outstanding_amount'), 2);
        $pendingTransfers = $this->pendingTransferTotal((int) $member->id);
        $payable = round(max(0, $outstanding - $pendingTransfers), 2);

        $savings = $this->savingsDeductionInfo($member);
        $isSaving = $method === MemberReceivablePayment::METHOD_SAVING_DEDUCTION;
        $max = $isSaving ? min($payable, $savings['usable']) : $payable;

        $error = match (true) {
            $amount <= 0 => null,
            $payable <= 0 => 'Anggota ini tidak punya tagihan yang perlu dibayar.',
            $isSaving && ! $savings['has_account'] => 'Anggota belum punya rekening Simpanan Sukarela. Pilih Tunai atau Transfer.',
            $amount > $payable => 'Jumlah melebihi sisa piutang (Rp '.$this->rupiah($payable).'). Kurangi jumlah bayar atau tekan Bayar semua.',
            $isSaving && $amount > $savings['usable'] && $savings['usable'] < $savings['balance'] => 'Saldo simpanan yang bisa dipakai hanya Rp '.$this->rupiah($savings['usable']).' karena sebagian ditahan untuk penarikan. Kurangi jumlah bayar atau pilih Tunai.',
            $isSaving && $amount > $savings['balance'] => 'Saldo simpanan hanya Rp '.$this->rupiah($savings['balance']).'. Kurangi jumlah bayar atau pilih Tunai.',
            default => null,
        };

        // Tunai dan potong simpanan langsung melunasi tagihan tertua dulu; transfer baru berlaku setelah dikonfirmasi.
        $left = $error === null ? $amount : 0.0;
        $lines = [];

        foreach ($receivables as $receivable) {
            $due = round((float) $receivable->outstanding_amount, 2);
            $applied = round(min($left, $due), 2);
            $left = round($left - $applied, 2);

            $lines[] = [
                'receivable_id' => (int) $receivable->id,
                'transaction_number' => $receivable->posTransaction?->transaction_number,
                'transaction_date' => $receivable->transaction_date->format('d/m/Y'),
                'due_date' => $receivable->due_date->format('d/m/Y'),
                'overdue' => $receivable->isOverdue(),
                'outstanding' => $due,
                'applied' => $applied,
                'remaining' => round($due - $applied, 2),
            ];
        }

        $appliedTotal = $error === null ? $amount : 0.0;
        $isImmediate = $method !== MemberReceivablePayment::METHOD_BANK_TRANSFER;

        return [
            'outstanding' => $outstanding,
            'pending_transfers' => $pendingTransfers,
            'payable' => $payable,
            'has_savings_account' => $savings['has_account'],
            'savings_balance' => $savings['balance'],
            'savings_held' => round($savings['balance'] - $savings['usable'], 2),
            'max_amount' => round(max(0, $max), 2),
            'lines' => $lines,
            'amount' => $amount,
            'applied_total' => $appliedTotal,
            'remaining_debt' => round($isImmediate ? $outstanding - $appliedTotal : $outstanding, 2),
            'savings_after' => $isSaving && $error === null ? round($savings['balance'] - $amount, 2) : null,
            'error' => $error,
        ];
    }

    /**
     * Apakah belanja kredit ini sudah dibayar selain dengan potong simpanan? Bila diretur, kelebihan bayarnya
     * dikembalikan tunai (termasuk yang dibayar transfer), jadi petugas harus menentukan laci mana yang
     * mengeluarkan uangnya.
     */
    public function mayNeedCashRefund(PosTransaction $transaction): bool
    {
        return MemberReceivableAllocation::query()
            ->active()
            ->whereHas('receivable', fn ($query) => $query->where('pos_transaction_id', $transaction->id))
            ->whereHas('payment', fn ($query) => $query
                ->where('method', '!=', MemberReceivablePayment::METHOD_SAVING_DEDUCTION)
                ->where('direction', MemberReceivablePayment::DIRECTION_PAYMENT)
                ->where('status', MemberReceivablePayment::STATUS_CONFIRMED))
            ->exists();
    }

    /** Anggota yang masih punya tagihan belanja kredit tidak boleh keluar (keputusan A11). */
    public function assertNoOutstandingReceivable(int $memberId): void
    {
        $outstanding = $this->outstandingTotal($memberId);

        if ($outstanding > 0) {
            throw MemberResignationOperationException::unprocessable(
                'Pengunduran diri ditahan karena anggota masih punya tagihan belanja kredit Rp '.$this->rupiah($outstanding).'. Lunasi tagihan terlebih dahulu.',
                'resignation.has_receivable',
            );
        }
    }

    /**
     * Anggota yang masih berutang tidak boleh dihapus: sesudahnya tagihannya tidak bisa dibayar atau diretur.
     * Baris anggota dikunci agar tidak ada belanja kredit baru yang masuk bersamaan.
     */
    public function assertMemberCanBeDeleted(Member $member): void
    {
        Member::withTrashed()->whereKey($member->id)->lockForUpdate()->first();
        $outstanding = $this->outstandingTotal((int) $member->id);

        if ($outstanding > 0) {
            throw new RuntimeException('Anggota masih punya tagihan belanja kredit Rp '.$this->rupiah($outstanding).'. Lunasi atau hapus buku tagihannya terlebih dahulu.');
        }
    }

    /** Tagihan yang dihapus buku sudah dibukukan sebagai kerugian, jadi belanjanya tidak boleh diretur, dibatalkan, atau dihapus. */
    public function assertSaleNotWrittenOff(PosTransaction $transaction): void
    {
        if (MemberReceivable::query()
            ->where('pos_transaction_id', $transaction->id)
            ->where('status', MemberReceivable::STATUS_WRITTEN_OFF)
            ->exists()) {
            throw new RuntimeException("Tagihan belanja kredit {$transaction->transaction_number} sudah dihapus buku, jadi transaksinya tidak dapat diretur, dibatalkan, atau dihapus.");
        }
    }

    /**
     * Riwayat kartu piutang: belanja, bayar, retur, hapus buku, dengan saldo berjalan.
     *
     * @return Collection<int, array{date: CarbonInterface, type: string, description: string, debit: float, credit: float, balance: float}>
     */
    public function ledger(Member $member, ?CarbonInterface $from = null, ?CarbonInterface $until = null): Collection
    {
        $rows = collect();

        $receivables = MemberReceivable::query()->where('member_id', $member->id)->with('posTransaction')->get();

        foreach ($receivables as $receivable) {
            $number = $receivable->posTransaction?->transaction_number ?? '#'.$receivable->pos_transaction_id;

            $rows->push([
                'date' => $receivable->created_at,
                'type' => 'Belanja',
                'description' => "Belanja kredit {$number}, jatuh tempo {$receivable->due_date->format('d/m/Y')}",
                'debit' => (float) $receivable->amount,
                'credit' => 0.0,
            ]);

            if ($receivable->status === MemberReceivable::STATUS_CANCELLED && $receivable->cancelled_at) {
                $rows->push([
                    'date' => $receivable->cancelled_at,
                    'type' => 'Retur',
                    'description' => "Retur {$number}",
                    'debit' => 0.0,
                    'credit' => (float) $receivable->amount,
                ]);
            }

            if ($receivable->status === MemberReceivable::STATUS_WRITTEN_OFF && $receivable->written_off_at) {
                $rows->push([
                    'date' => $receivable->written_off_at,
                    'type' => 'Hapus buku',
                    'description' => "Hapus buku {$number} ({$receivable->write_off_decision_ref})",
                    'debit' => 0.0,
                    'credit' => (float) $receivable->outstanding_amount,
                ]);
            }
        }

        $payments = MemberReceivablePayment::query()
            ->where('member_id', $member->id)
            ->whereIn('status', [MemberReceivablePayment::STATUS_CONFIRMED, MemberReceivablePayment::STATUS_CANCELLED])
            ->get();

        foreach ($payments as $payment) {
            if ($payment->status === MemberReceivablePayment::STATUS_CANCELLED && $payment->confirmed_at === null) {
                continue;
            }

            $method = MemberReceivablePayment::methodLabels()[$payment->method] ?? $payment->method;

            if ($payment->isRefund()) {
                $rows->push([
                    'date' => $payment->paid_at,
                    'type' => 'Pengembalian',
                    'description' => "Kelebihan bayar dikembalikan {$payment->payment_number}",
                    'debit' => (float) $payment->amount,
                    'credit' => 0.0,
                ]);

                continue;
            }

            $rows->push([
                'date' => $payment->confirmed_at ?? $payment->paid_at,
                'type' => 'Bayar',
                'description' => "Pelunasan {$payment->payment_number} ({$method})",
                'debit' => 0.0,
                'credit' => (float) $payment->amount,
            ]);

            if ($payment->status === MemberReceivablePayment::STATUS_CANCELLED) {
                $rows->push([
                    'date' => $payment->cancelled_at,
                    'type' => 'Batal bayar',
                    'description' => "Pembatalan {$payment->payment_number}: {$payment->cancel_reason}",
                    'debit' => (float) $payment->amount,
                    'credit' => 0.0,
                ]);
            }
        }

        $balance = 0.0;

        return $rows
            ->sortBy(fn (array $row): string => $row['date']->format('Y-m-d H:i:s'))
            ->values()
            ->map(function (array $row) use (&$balance): array {
                $balance = round($balance + $row['debit'] - $row['credit'], 2);

                return [...$row, 'balance' => $balance];
            })
            ->filter(fn (array $row): bool => ($from === null || $row['date']->gte($from->copy()->startOfDay()))
                && ($until === null || $row['date']->lte($until->copy()->endOfDay())))
            ->values();
    }

    /** Rekening Simpanan Sukarela anggota, bila sudah ada. */
    private function voluntarySavingAccount(Member $member): ?SavingAccount
    {
        $typeIds = SavingType::query()
            ->where('cooperative_id', $member->cooperative_id)
            ->where(fn ($query) => $query->where('name', 'LIKE', '%sukarela%')->orWhere('name', 'LIKE', '%voluntary%'))
            ->pluck('id');

        return SavingAccount::query()
            ->where('member_id', $member->id)
            ->where('cooperative_id', $member->cooperative_id)
            ->whereIn('saving_type_id', $typeIds)
            ->first();
    }

    /**
     * Potong Simpanan Sukarela untuk pelunasan, tanpa persetujuan tertulis dan tanpa saldo minimal.
     * Saldo yang ditahan untuk penarikan yang belum dicairkan tidak ikut dipakai.
     * Memakai transaksi penarikan dengan penguncian rekening seperti pencairan penarikan; jurnalnya dibuat MemberCreditJournalService (Debit 2101, Kredit piutang), bukan
     * jurnal penarikan biasa yang mengkredit Kas.
     */
    private function deductVoluntarySavings(Member $member, float $amount, User $actor): SavingTransaction
    {
        $account = $this->voluntarySavingAccount($member);

        if (! $account) {
            throw new RuntimeException('Anggota belum punya rekening Simpanan Sukarela.');
        }

        $account = SavingAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
        $balanceBefore = round((float) $account->balance, 2);

        $usable = $this->savingUsage->usableAmountFor($account);

        // Saldo boleh dipakai sampai habis, kecuali yang ditahan untuk penarikan yang belum dicairkan.
        if ($amount > $usable) {
            throw new RuntimeException(sprintf(
                $usable < $balanceBefore
                    ? 'Saldo Simpanan Sukarela yang bisa dipakai Rp %s (sebagian ditahan untuk penarikan) tidak cukup untuk membayar Rp %s.'
                    : 'Saldo Simpanan Sukarela Rp %s tidak cukup untuk membayar Rp %s.',
                $this->rupiah($usable),
                $this->rupiah($amount),
            ));
        }

        $balanceAfter = round($balanceBefore - $amount, 2);

        $account->forceFill([
            'balance' => $balanceAfter,
            'total_withdrawals' => round((float) $account->total_withdrawals + $amount, 2),
        ])->save();

        return $this->savingTransaction(
            $account,
            'penarikan',
            $amount,
            $balanceBefore,
            $balanceAfter,
            $actor,
            'Potong simpanan untuk pelunasan kredit anggota',
        );
    }

    /** Kembalikan jumlah ke Simpanan Sukarela (pembatalan potong simpanan atau kelebihan bayar karena retur). */
    private function creditBackToSavings(int $savingAccountId, float $amount, ?User $actor, string $description): SavingTransaction
    {
        $account = SavingAccount::query()->whereKey($savingAccountId)->lockForUpdate()->firstOrFail();
        $balanceBefore = round((float) $account->balance, 2);
        $balanceAfter = round($balanceBefore + $amount, 2);

        $account->forceFill([
            'balance' => $balanceAfter,
            'total_deposits' => round((float) $account->total_deposits + $amount, 2),
        ])->save();

        return $this->savingTransaction($account, 'sukarela', $amount, $balanceBefore, $balanceAfter, $actor, $description);
    }

    private function savingTransaction(SavingAccount $account, string $type, float $amount, float $before, float $after, ?User $actor, string $description): SavingTransaction
    {
        // Transaksi simpanan wajib punya metode bayar; ini transaksi internal, jadi pakai metode kredit anggota
        // koperasi, atau metode aktif pertama bila belum ada.
        $paymentMethod = PaymentMethod::query()
            ->where('cooperative_id', $account->cooperative_id)
            ->where('is_active', true)
            ->where('type', '!=', PaymentMethod::TYPE_SAVING_BALANCE)
            ->orderByRaw('type = ? desc', [PaymentMethod::TYPE_MEMBER_CREDIT])
            ->orderBy('id')
            ->first();

        if (! $paymentMethod) {
            throw new RuntimeException('Koperasi belum punya metode pembayaran aktif.');
        }

        return SavingTransaction::create([
            'cooperative_id' => $account->cooperative_id,
            'saving_account_id' => $account->id,
            'processed_by' => $actor?->id,
            'transaction_type' => $type,
            'amount' => $amount,
            'balance_before' => $before,
            'balance_after' => $after,
            'payment_method_id' => $paymentMethod->id,
            'confirmation_status' => 'confirmed',
            'description' => $description.' '.MemberCreditJournalService::SAVING_OFFSET_MARKER,
            'reference_number' => NumberGenerator::generateSavingTransactionReferenceNumber((int) $account->cooperative_id),
            'transaction_date' => now()->toDateString(),
        ]);
    }

    /**
     * Pakai pembayaran untuk tagihan terbuka anggota, tertua dulu (keputusan A5).
     *
     * @return float Sisa yang tidak terpakai.
     */
    private function allocate(MemberReceivablePayment $payment, ?float $amount = null): float
    {
        $remaining = round($amount ?? (float) $payment->amount, 2);

        $receivables = MemberReceivable::query()
            ->where('member_id', $payment->member_id)
            ->open()
            ->where('outstanding_amount', '>', 0)
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($receivables as $receivable) {
            if ($remaining <= 0) {
                break;
            }

            $portion = round(min($remaining, (float) $receivable->outstanding_amount), 2);

            MemberReceivableAllocation::create([
                'member_receivable_payment_id' => $payment->id,
                'member_receivable_id' => $receivable->id,
                'amount' => $portion,
            ]);

            $outstanding = round((float) $receivable->outstanding_amount - $portion, 2);

            $receivable->forceFill([
                'paid_amount' => round((float) $receivable->paid_amount + $portion, 2),
                'outstanding_amount' => $outstanding,
                'status' => $outstanding <= 0 ? MemberReceivable::STATUS_PAID : MemberReceivable::STATUS_OPEN,
                'paid_at' => $outstanding <= 0 ? now() : null,
            ])->save();

            $remaining = round($remaining - $portion, 2);
        }

        if ($remaining > 0 && $amount === null) {
            // receivePayment sudah membatasi jumlah bayar; bila tetap bersisa, data berubah di tengah jalan.
            Log::warning("MemberCreditService: pembayaran #{$payment->id} bersisa Rp {$remaining} setelah alokasi.");

            throw new RuntimeException('Jumlah bayar melebihi sisa tagihan anggota.');
        }

        return max(0.0, $remaining);
    }

    private function releaseAllocation(MemberReceivableAllocation $allocation): void
    {
        $receivable = MemberReceivable::query()->whereKey($allocation->member_receivable_id)->lockForUpdate()->firstOrFail();

        $allocation->forceFill(['released_at' => now()])->save();

        if (in_array($receivable->status, [MemberReceivable::STATUS_OPEN, MemberReceivable::STATUS_PAID], true)) {
            $receivable->forceFill([
                'paid_amount' => round((float) $receivable->paid_amount - (float) $allocation->amount, 2),
                'outstanding_amount' => round((float) $receivable->outstanding_amount + (float) $allocation->amount, 2),
                'status' => MemberReceivable::STATUS_OPEN,
                'paid_at' => null,
            ])->save();
        }
    }

    /** Kunci baris anggota; semua perubahan piutang anggota yang sama berjalan berurutan. */
    private function lockMember(int $memberId, int $cooperativeId): Member
    {
        $member = Member::query()
            ->whereKey($memberId)
            ->where('cooperative_id', $cooperativeId)
            ->lockForUpdate()
            ->first();

        if (! $member) {
            throw new RuntimeException('Anggota tidak ditemukan di koperasi ini.');
        }

        return $member;
    }

    private function paymentNumber(int $cooperativeId): string
    {
        return NumberGenerator::generateMemberReceivablePaymentNumber($cooperativeId);
    }

    private function rupiah(float $amount): string
    {
        return number_format($amount, 0, ',', '.');
    }
}
