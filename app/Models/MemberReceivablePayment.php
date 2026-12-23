<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pelunasan tagihan belanja kredit (arah payment), atau pengembalian kelebihan bayar ke anggota setelah
 * retur (arah refund). Tidak bisa dihapus: salah input dibatalkan dengan alasan, jejaknya tetap tersimpan.
 */
class MemberReceivablePayment extends Model
{
    public const DIRECTION_PAYMENT = 'payment';

    public const DIRECTION_REFUND = 'refund';

    public const METHOD_CASH = 'cash';

    public const METHOD_BANK_TRANSFER = 'bank_transfer';

    /** Dipotong dari saldo Simpanan Sukarela anggota. */
    public const METHOD_SAVING_DEDUCTION = 'saving_deduction';

    /**
     * Fitur potong gaji sudah dihapus dan tidak bisa dipilih lagi. Konstanta dan labelnya dipertahankan
     * agar pelunasan lama yang memakai metode ini tetap terbaca di riwayat, kartu piutang, dan jurnal.
     */
    public const METHOD_PAYROLL_DEDUCTION = 'payroll_deduction';

    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'cooperative_id',
        'member_id',
        'payment_number',
        'direction',
        'method',
        'amount',
        'status',
        'reference',
        'notes',
        'idempotency_key',
        'pos_shift_id',
        'source_receivable_id',
        'saving_transaction_id',
        'received_by',
        'paid_at',
        'confirmed_at',
        'confirmed_by',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'cancel_shift_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Metode yang boleh dipilih untuk pelunasan baru.
     *
     * @return array<string, string>
     */
    public static function selectableMethodLabels(): array
    {
        return array_diff_key(self::methodLabels(), [self::METHOD_PAYROLL_DEDUCTION => true]);
    }

    /**
     * Semua label metode, termasuk metode lama yang sudah tidak bisa dipilih (untuk menampilkan riwayat).
     *
     * @return array<string, string>
     */
    public static function methodLabels(): array
    {
        return [
            self::METHOD_CASH => 'Tunai',
            self::METHOD_BANK_TRANSFER => 'Transfer bank',
            self::METHOD_SAVING_DEDUCTION => 'Potong simpanan sukarela',
            self::METHOD_PAYROLL_DEDUCTION => 'Potong gaji',
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_PENDING => 'Menunggu konfirmasi',
            self::STATUS_CONFIRMED => 'Diterima',
            self::STATUS_CANCELLED => 'Dibatalkan',
        ];
    }

    public function isCash(): bool
    {
        return $this->method === self::METHOD_CASH;
    }

    public function isSavingDeduction(): bool
    {
        return $this->method === self::METHOD_SAVING_DEDUCTION;
    }

    public function savingTransaction(): BelongsTo
    {
        return $this->belongsTo(SavingTransaction::class)->withTrashed();
    }

    public function isRefund(): bool
    {
        return $this->direction === self::DIRECTION_REFUND;
    }

    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_CONFIRMED);
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(PosShift::class, 'pos_shift_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(MemberReceivableAllocation::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
