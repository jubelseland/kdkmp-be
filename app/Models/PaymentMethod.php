<?php

namespace App\Models;

use App\Enums\PaymentMode;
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
    ];

    protected $casts = [
        'payment_mode' => PaymentMode::class,
        'account_details' => 'array',
        'allowed_transaction_types' => 'array',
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

    /** Kredit anggota hanya dipakai di kasir; tidak untuk aplikasi anggota, simpanan, atau pinjaman. */
    public function scopeExceptMemberCredit(Builder $query): Builder
    {
        return $query->where('type', '!=', self::TYPE_MEMBER_CREDIT);
    }

    /**
     * Metode yang boleh dipakai kasir: tunai, transfer manual, QRIS statis, dan kredit anggota.
     * Virtual Account dan metode otomatis lain dibayar belakangan lewat gateway, sedangkan kasir
     * langsung menganggap transaksinya lunas, jadi tidak boleh tampil di kasir.
     */
    public function scopeForCashier(Builder $query): Builder
    {
        return $query
            ->where('type', '!=', 'virtual_account')
            ->where(fn (Builder $inner) => $inner
                ->whereNull('payment_mode')
                ->orWhere('payment_mode', '!=', PaymentMode::Automatic->value));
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
