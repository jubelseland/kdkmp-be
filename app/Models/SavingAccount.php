<?php

namespace App\Models;

use App\Traits\GuardsFinancialDeletion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SavingAccount extends Model
{
    use GuardsFinancialDeletion, SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'member_id',
        'saving_type_id',
        'account_number',
        'balance',
        'total_deposits',
        'total_withdrawals',
        'opening_balance',
        'opening_imported_at',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'total_deposits' => 'decimal:2',
        'total_withdrawals' => 'decimal:2',
        'opening_balance' => 'decimal:2',
        'opening_imported_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the saving account.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the member that owns the saving account.
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the saving type that owns the saving account.
     */
    public function savingType(): BelongsTo
    {
        return $this->belongsTo(SavingType::class);
    }

    /**
     * Get the saving transactions for the saving account.
     */
    public function savingTransactions(): HasMany
    {
        return $this->hasMany(SavingTransaction::class);
    }

    /**
     * Get the saving withdrawals for the saving account.
     */
    public function savingWithdrawals(): HasMany
    {
        return $this->hasMany(SavingWithdrawal::class);
    }

    /**
     * Saldo yang bisa ditarik untuk ditampilkan ke anggota: saldo dikurangi penarikan yang belum dicairkan,
     * dan nol bila jenis simpanannya tidak bisa ditarik. Tidak mengunci baris; bila daftar dimuat dengan
     * withSum 'reserved_amount' tidak ada query tambahan.
     */
    public function getAvailableBalanceAttribute(): float
    {
        if ($this->savingType?->is_withdrawable === false) {
            return 0.0;
        }

        $reserved = array_key_exists('reserved_amount', $this->attributes)
            ? (float) $this->attributes['reserved_amount']
            : (float) $this->savingWithdrawals()->whereIn('status', ['requested', 'approved'])->sum('amount');

        return max(0.0, (float) $this->balance - $reserved);
    }

    /**
     * Saldo yang masih bisa diajukan untuk ditarik setelah dikurangi penarikan yang belum dicairkan.
     * Query-nya mengunci baris, jadi panggil di dalam transaksi setelah rekening dikunci.
     *
     * @param  list<string>  $reservedStatuses
     */
    public function availableForWithdrawal(array $reservedStatuses = ['requested', 'approved'], ?int $exceptWithdrawalId = null): float
    {
        $reserved = $this->savingWithdrawals()
            ->whereIn('status', $reservedStatuses)
            ->when($exceptWithdrawalId, fn ($query) => $query->whereKeyNot($exceptWithdrawalId))
            ->lockForUpdate()
            ->pluck('amount')
            ->sum();

        return max(0.0, (float) $this->balance - (float) $reserved);
    }

    public function isDeletionLocked(bool $forceDelete = false): bool
    {
        return (float) $this->balance !== 0.0
            || $this->savingTransactions()->where('confirmation_status', 'pending')->exists()
            || $this->savingTransactions()->withTrashed()->where('confirmation_status', 'confirmed')->exists()
            || $this->savingWithdrawals()->whereIn('status', ['requested', 'approved'])->exists()
            || $this->savingWithdrawals()->withTrashed()->where('status', 'disbursed')->exists();
    }
}
