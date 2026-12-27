<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Models\ConsignmentCount;
use App\Models\ConsignmentReceipt;
use App\Models\ConsignmentReturn;
use App\Models\ConsignmentSettlement;
use App\Models\CourierWithdrawal;
use App\Models\Inventory;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\MemberReceivablePayment;
use App\Models\MemberResignation;
use App\Models\Order;
use App\Models\PosTransaction;
use App\Models\ProgramAccount;
use App\Models\ProgramPackage;
use App\Models\ProgramTransaction;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Support\MemberNumberGenerator;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Single source of truth untuk seluruh nomor referensi / transaksi aplikasi.
 */
class NumberGenerator
{
    public static function generateTransactionNumber(int $storeId): string
    {
        $date = date('Ymd');
        $storeCode = str_pad((string) $storeId, 2, '0', STR_PAD_LEFT);
        $prefix = "TRX-ST{$storeCode}-{$date}-";

        $lastTransaction = PosTransaction::withTrashed()
            ->where('store_id', $storeId)
            ->where('transaction_number', 'LIKE', $prefix.'%')
            ->orderByDesc('transaction_number')
            ->lockForUpdate()
            ->first();

        if ($lastTransaction && preg_match('/-(\d+)$/', $lastTransaction->transaction_number, $matches)) {
            $sequence = (int) $matches[1] + 1;
        } else {
            $sequence = 1;
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Nomor transaksi POS per koperasi.
     * Format: TRX{Ymd}{seq4} — mis. TRX202504080003
     */
    public static function generatePosTransactionNumber(int $cooperativeId): string
    {
        return self::withPosTransactionLock($cooperativeId, function () use ($cooperativeId): string {
            $today = now()->toDateString();

            $last = PosTransaction::withTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->whereNull('replaces_transaction_id')
                ->whereOnDate('transaction_date', $today)
                ->orderByDesc('id')
                ->value('transaction_number');

            if ($last && preg_match('/(\d{4})$/', $last, $m)) {
                $nextSeq = (int) $m[1] + 1;
            } else {
                $nextSeq = 1;
            }

            return 'TRX'.now()->format('Ymd').str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        });
    }

    /**
     * Nomor struk pengganti setelah retur sebagian: nomor struk asal ditambah "-R1", "-R2", dan seterusnya.
     * Tidak memakai urutan harian, karena tanggalnya mengikuti struk asal.
     */
    public static function generatePosReplacementNumber(PosTransaction $original): string
    {
        $base = preg_replace('/-R\d+$/', '', (string) $original->transaction_number);
        $used = PosTransaction::withTrashed()
            ->where('cooperative_id', $original->cooperative_id)
            ->whereNotNull('replaces_transaction_id')
            ->where('transaction_number', 'LIKE', $base.'-R%')
            ->count();

        return $base.'-R'.($used + 1);
    }

    /**
     * Jalankan callback sambil memegang kunci nomor transaksi POS milik koperasi.
     *
     * Bungkus seluruh DB transaction checkout dengan method ini: kunci baru boleh dilepas setelah
     * transaksi tersimpan (commit), agar kasir lain tidak membaca nomor terakhir yang sama.
     * Kunci MySQL boleh diambil berulang oleh koneksi yang sama, jadi pemanggilan bersarang aman.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     *
     * @throws RuntimeException jika gagal acquire lock dalam 10 detik
     */
    public static function withPosTransactionLock(int $cooperativeId, Closure $callback): mixed
    {
        $lockName = "pos_txn_{$cooperativeId}";

        $locked = DB::selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lockName]);

        if (! $locked || ! $locked->acquired) {
            throw new RuntimeException('Gagal mengunci nomor transaksi. Coba lagi sebentar.');
        }

        try {
            return $callback();
        } finally {
            DB::statement('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }

    public static function generateInventoryNumber(string $type, int $cooperativeId): string
    {
        $date = date('Ymd');
        $typeCode = strtoupper($type);
        $coopCode = str_pad((string) $cooperativeId, 3, '0', STR_PAD_LEFT);
        $prefix = "INV-{$coopCode}-{$typeCode}-{$date}-";

        $lastInventory = Inventory::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('reference_number', 'LIKE', $prefix.'%')
            ->orderByDesc('reference_number')
            ->lockForUpdate()
            ->first();

        if ($lastInventory && preg_match('/-(\d+)$/', $lastInventory->reference_number, $matches)) {
            $sequence = (int) $matches[1] + 1;
        } else {
            $sequence = 1;
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public static function generateMemberNumber(int $cooperativeId, ?CarbonInterface $joinDate = null): string
    {
        return MemberNumberGenerator::generate($cooperativeId, $joinDate);
    }

    public static function generateTrackingNumber(int $cooperativeId): string
    {
        $prefix = 'KDM';
        $date = now()->format('Ymd');

        for ($attempts = 0; $attempts < 50; $attempts++) {
            $candidate = $prefix.$date.strtoupper(Str::random(4));

            $exists = Order::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('tracking_number', $candidate)
                ->withTrashed()
                ->exists();

            if (! $exists) {
                return $candidate;
            }
        }

        throw new RuntimeException('Unable to generate unique tracking number after 50 attempts');
    }

    public static function generateProgramAccountNumber(int $programPackageId): string
    {
        $package = ProgramPackage::query()->with('programType')->find($programPackageId);

        if (! $package) {
            throw new InvalidArgumentException("Program package dengan ID {$programPackageId} tidak ditemukan");
        }

        if (! $package->programType) {
            throw new InvalidArgumentException("Program package dengan ID {$programPackageId} tidak memiliki program type");
        }

        $programTypeCode = strtoupper($package->programType->code);
        $currentYear = date('Y');

        $lastAccount = ProgramAccount::withTrashed()
            ->where('account_number', 'like', "{$programTypeCode}-{$currentYear}-%")
            ->orderByDesc('account_number')
            ->lockForUpdate()
            ->first();

        $nextNumber = $lastAccount
            ? ((int) substr($lastAccount->account_number, -3) + 1)
            : 1;

        return "{$programTypeCode}-{$currentYear}-".str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
    }

    public static function generateProgramTransactionReferenceNumber(int $cooperativeId): string
    {
        return self::uniqueWithRandomPrefix(
            'PTRX'.date('Ymd'),
            fn (string $number): bool => ProgramTransaction::withTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('reference_number', $number)
                ->exists(),
            'Gagal membuat nomor referensi transaksi program.',
        );
    }

    public static function generateResignationNumber(?int $cooperativeId = null): string
    {
        if (! $cooperativeId) {
            throw new InvalidArgumentException('cooperative_id is required for resignation number generation');
        }

        return self::uniqueWithRandomPrefix(
            'RES'.date('Ymd'),
            fn (string $number): bool => MemberResignation::withTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('resignation_number', $number)
                ->exists(),
            'Gagal membuat nomor pengunduran diri.',
        );
    }

    /**
     * Format: TRX{dmY}{4 letters} — contoh: TRX17072026MGEO
     */
    public static function generateSavingTransactionReferenceNumber(int $cooperativeId): string
    {
        return self::uniqueWithRandomPrefix(
            'TRX'.now()->format('dmY'),
            fn (string $number): bool => SavingTransaction::withTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('reference_number', $number)
                ->exists(),
            'Gagal membuat nomor referensi transaksi simpanan.',
        );
    }

    public static function generateWithdrawalBankReference(int $cooperativeId): string
    {
        return self::uniqueWithRandomPrefix(
            'WD'.date('Ymd'),
            fn (string $number): bool => SavingWithdrawal::withTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('bank_reference_number', $number)
                ->exists(),
            'Gagal membuat nomor referensi penarikan.',
        );
    }

    public static function generateLoanNumber(int $cooperativeId): string
    {
        return self::uniqueWithRandomPrefix(
            'LOAN'.date('Ymd'),
            fn (string $number): bool => Loan::withTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('loan_number', $number)
                ->exists(),
            'Gagal membuat nomor pinjaman.',
        );
    }

    public static function generateLoanPaymentReference(int $cooperativeId): string
    {
        return self::uniqueWithRandomPrefix(
            'LPAY'.date('Ymd'),
            fn (string $number): bool => LoanPayment::withTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('reference_number', $number)
                ->exists(),
            'Gagal membuat nomor referensi pembayaran pinjaman.',
        );
    }

    /** Nomor pelunasan / pengembalian belanja kredit anggota. Format: PKA{Ymd}{acak}. */
    public static function generateMemberReceivablePaymentNumber(int $cooperativeId): string
    {
        return self::uniqueWithRandomPrefix(
            'PKA'.date('Ymd'),
            fn (string $number): bool => MemberReceivablePayment::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('payment_number', $number)
                ->exists(),
            'Gagal membuat nomor pelunasan piutang.',
        );
    }

    /** Nomor titip masuk. Format: TTP{Ymd}{acak}. */
    public static function generateConsignmentReceiptNumber(int $cooperativeId): string
    {
        return self::uniqueWithRandomPrefix(
            'TTP'.date('Ymd'),
            fn (string $number): bool => ConsignmentReceipt::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('receipt_number', $number)
                ->exists(),
            'Gagal membuat nomor titip masuk.',
        );
    }

    /** Nomor hitung sisa barang titipan. Format: HST{Ymd}{acak}. */
    public static function generateConsignmentCountNumber(int $cooperativeId): string
    {
        return self::uniqueWithRandomPrefix(
            'HST'.date('Ymd'),
            fn (string $number): bool => ConsignmentCount::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('count_number', $number)
                ->exists(),
            'Gagal membuat nomor hitung sisa.',
        );
    }

    /** Nomor Retur Konsinyasi. Format: RTK{Ymd}{acak}. */
    public static function generateConsignmentReturnNumber(int $cooperativeId): string
    {
        return self::uniqueWithRandomPrefix(
            'RTK'.date('Ymd'),
            fn (string $number): bool => ConsignmentReturn::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('return_number', $number)
                ->exists(),
            'Gagal membuat nomor retur konsinyasi.',
        );
    }

    /** Nomor pembayaran penitip. Format: BPT{Ymd}{acak}. */
    public static function generateConsignmentSettlementNumber(int $cooperativeId): string
    {
        return self::uniqueWithRandomPrefix(
            'BPT'.date('Ymd'),
            fn (string $number): bool => ConsignmentSettlement::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('settlement_number', $number)
                ->exists(),
            'Gagal membuat nomor pembayaran penitip.',
        );
    }

    public static function generateOrderNumber(int $cooperativeId): string
    {
        return self::uniqueWithRandomPrefix(
            'ORD'.date('Ymd'),
            fn (string $number): bool => Order::withTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('order_number', $number)
                ->exists(),
            'Gagal membuat nomor pesanan.',
        );
    }

    public static function generateCourierWithdrawalNumber(int $cooperativeId): string
    {
        return self::uniqueWithRandomPrefix(
            'CWD'.date('Ymd'),
            fn (string $number): bool => CourierWithdrawal::withTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('withdrawal_number', $number)
                ->exists(),
            'Gagal membuat nomor penarikan kurir.',
        );
    }

    /**
     * Format: SHU{dmY}{4 letters} — contoh: SHU22072026ABCD
     */
    public static function generateShuPayoutReference(int $cooperativeId): string
    {
        return self::uniqueWithRandomPrefix(
            'SHU'.now()->format('dmY'),
            fn (string $number): bool => SavingTransaction::withTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('reference_number', $number)
                ->exists(),
            'Gagal membuat nomor referensi pencairan SHU.',
        );
    }

    public static function generateJournalNumber(
        int $cooperativeId,
        ?string $journalType = null,
        mixed $journalDate = null,
    ): string {
        $periodDate = $journalDate ? Carbon::parse($journalDate) : now();
        $type = $journalType ?? 'general';
        $typeCode = self::journalTypeCode($type);
        $prefix = sprintf('%s/%s/%s', $typeCode, $periodDate->format('Y'), $periodDate->format('m'));

        $lastNumber = JournalEntry::query()
            ->withTrashed()
            ->where('cooperative_id', $cooperativeId)
            ->where('journal_type', $type)
            ->where('journal_date', '>=', $periodDate->copy()->startOfMonth()->toDateString())
            ->where('journal_date', '<=', $periodDate->copy()->endOfMonth()->toDateString())
            ->where('journal_number', 'like', "{$prefix}/%")
            ->orderByDesc('journal_number')
            ->lockForUpdate()
            ->value('journal_number');

        $sequence = $lastNumber
            ? ((int) Str::afterLast($lastNumber, '/') + 1)
            : 1;

        return sprintf('%s/%04d', $prefix, $sequence);
    }

    public static function journalTypeCode(string $journalType): string
    {
        return match ($journalType) {
            'general' => 'JU',
            'auto' => 'OT',
            'adjusting' => 'ADJ',
            'closing' => 'CLS',
            'opening_balance' => 'OB',
            default => 'JU',
        };
    }

    public static function resolveSavingTransactionType(string $savingTypeName): string
    {
        $name = strtoupper(trim($savingTypeName));

        if (str_contains($name, 'POKOK')) {
            return 'pokok';
        }

        if (str_contains($name, 'WAJIB')) {
            return 'wajib';
        }

        return 'sukarela';
    }

    public static function generateSavingAccountNumber(SavingType $savingType): string
    {
        $currentYear = date('Y');

        $typeCode = match (strtolower($savingType->name)) {
            'simpanan pokok' => '001',
            'simpanan wajib' => '002',
            'simpanan sukarela' => '003',
            'simpanan berjangka' => '004',
            'simpanan hari tua' => '005',
            default => '999',
        };

        $lastAccount = SavingAccount::withTrashed()
            ->where('account_number', 'like', $currentYear.$typeCode.'%')
            ->orderByDesc('account_number')
            ->first();

        $nextNumber = $lastAccount
            ? ((int) substr($lastAccount->account_number, -3) + 1)
            : 1;

        return $currentYear.$typeCode.str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param  callable(string): bool  $exists
     */
    private static function uniqueWithRandomPrefix(string $prefix, callable $exists, string $failureMessage): string
    {
        for ($i = 0; $i < 20; $i++) {
            $number = $prefix.strtoupper(Str::random(4));

            if (! $exists($number)) {
                return $number;
            }
        }

        throw new RuntimeException($failureMessage);
    }
}
