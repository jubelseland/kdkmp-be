<?php

namespace App\Models;

use App\Enums\PaymentMode;
use App\Enums\SavingBalanceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PaymentMethod extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'name',
        'type',
        'payment_mode',
        'account_details',
        'is_active',
        'requires_proof',
        'icon',
        'allowed_transaction_types',
        'saving_balance_scope',
    ];

    protected $casts = [
        'payment_mode' => PaymentMode::class,
        'account_details' => 'array',
        'allowed_transaction_types' => 'array',
        'saving_balance_scope' => SavingBalanceScope::class,
        'is_active' => 'boolean',
        'requires_proof' => 'boolean',
        'display_order' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    public function isAutomatic(): bool
    {
        return $this->payment_mode === PaymentMode::Automatic;
    }

    public function isManual(): bool
    {
        return $this->payment_mode === PaymentMode::Manual || $this->payment_mode === null;
    }

    /** Jenis metode untuk belanja kredit anggota (bayar belakangan, menjadi piutang). */
    public const TYPE_MEMBER_CREDIT = 'member_credit';

    /** Belanja kredit anggota: tidak ada uang masuk saat transaksi. */
    public function isMemberCredit(): bool
    {
        return $this->type === self::TYPE_MEMBER_CREDIT;
    }

    /** Jenis metode yang tidak menggerakkan uang tunai di laci kasir. */
    public const TYPES_WITHOUT_CASH_MOVEMENT = [self::TYPE_MEMBER_CREDIT, self::TYPE_SAVING_BALANCE];

    /** Membayar dengan saldo simpanan anggota; cakupannya diatur di `saving_balance_scope`. */
    public const TYPE_SAVING_BALANCE = 'saving_balance';

    public function isSavingBalance(): bool
    {
        return $this->type === self::TYPE_SAVING_BALANCE;
    }

    /**
     * Apakah saldo jenis simpanan ini boleh dipakai lewat metode ini. Simpanan wajib tidak pernah boleh,
     * apa pun cakupannya. "Sukarela" dikenali dari namanya, seperti pencairan SHU.
     */
    public function allowsSavingType(SavingType $savingType): bool
    {
        if (! $this->isSavingBalance() || ! $this->is_active || $this->saving_balance_scope === null) {
            return false;
        }

        if ($savingType->is_mandatory || ! $savingType->is_withdrawable || ! $savingType->is_active) {
            return false;
        }

        if ((int) $savingType->cooperative_id !== (int) $this->cooperative_id) {
            return false;
        }

        return match ($this->saving_balance_scope) {
            SavingBalanceScope::Withdrawable => true,
            SavingBalanceScope::Voluntary => str_contains(mb_strtolower((string) $savingType->name), 'sukarela'),
        };
    }

    /** Menyembunyikan metode otomatis (VA BTN) selama integrasinya dimatikan. */
    public function scopeExceptDisabledGateway(Builder $query): Builder
    {
        if (config('services.btn.va_enabled')) {
            return $query;
        }

        return $query->where(fn (Builder $inner) => $inner
            ->whereNull('payment_mode')
            ->orWhere('payment_mode', '!=', PaymentMode::Automatic->value));
    }

    /**
     * Metode yang hanya dipakai di jalurnya sendiri (kredit anggota di kasir, saldo simpanan): tidak untuk
     * simpanan, pinjaman, atau pembayaran yang butuh uang masuk langsung.
     */
    public function scopeExceptInternalMethods(Builder $query): Builder
    {
        return $query->whereNotIn('type', self::TYPES_WITHOUT_CASH_MOVEMENT);
    }

    /**
     * Metode yang boleh dipakai kasir: tunai, transfer manual, QRIS statis, dan kredit anggota.
     * Virtual Account dan metode otomatis lain dibayar belakangan lewat gateway, sedangkan kasir
     * langsung menganggap transaksinya lunas, jadi tidak boleh tampil di kasir.
     */
    public function scopeForCashier(Builder $query): Builder
    {
        return $query
            // Saldo simpanan hanya untuk kasir online (scopeForOnlineCashier); kasir offline tidak bisa memeriksa PIN dan saldo.
            ->where('type', '!=', self::TYPE_SAVING_BALANCE)
            ->where('type', '!=', 'virtual_account')
            ->where(fn (Builder $inner) => $inner
                ->whereNull('payment_mode')
                ->orWhere('payment_mode', '!=', PaymentMode::Automatic->value));
    }

    /**
     * Metode kasir online: yang boleh di kasir biasa, ditambah saldo simpanan yang sudah dikonfigurasi. Kasir offline
     * tidak memakainya (forCashier) karena PIN dan saldo hanya bisa diperiksa server.
     */
    public function scopeForOnlineCashier(Builder $query): Builder
    {
        return $query->where(fn (Builder $inner) => $inner
            ->where(fn (Builder $cashier) => $cashier->forCashier())
            ->orWhere(fn (Builder $savingBalance) => $savingBalance
                ->where('type', self::TYPE_SAVING_BALANCE)
                ->whereNotNull('saving_balance_scope')));
    }

    /** Metode boleh dipakai untuk jenis transaksi ini; daftar kosong berarti semua jenis. */
    public function isAvailableFor(string $transactionType): bool
    {
        $allowed = $this->allowed_transaction_types ?? [];

        return $allowed === [] || in_array($transactionType, $allowed, true);
    }

    /** Uang tunai yang masuk ke laci kasir. */
    public function isCash(): bool
    {
        return $this->type === 'cash' || strtoupper((string) ($this->code ?? '')) === 'CASH';
    }

    /**
     * Get the cooperative that owns the payment method.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the saving transactions for the payment method.
     */
    public function savingTransactions(): HasMany
    {
        return $this->hasMany(SavingTransaction::class);
    }
}
