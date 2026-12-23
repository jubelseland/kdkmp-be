<?php

namespace App\Models;

use App\Enums\SavingInterestBasis;
use App\Enums\SavingInterestPayout;
use App\Traits\GuardsFinancialDeletion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SavingType extends Model
{
    use GuardsFinancialDeletion, SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'name',
        'code',
        'minimum_amount',
        'is_mandatory',
        'is_withdrawable',
        'counts_for_shu_capital',
        'interest_rate',
        'interest_basis',
        'interest_payout',
        'is_auto_generate_monthly',
        'monthly_due_date',
        'description',
        'is_active',
    ];

    protected $casts = [
        'minimum_amount' => 'decimal:2',
        'is_mandatory' => 'boolean',
        'is_withdrawable' => 'boolean',
        'counts_for_shu_capital' => 'boolean',
        'interest_rate' => 'decimal:2',
        'interest_basis' => SavingInterestBasis::class,
        'interest_payout' => SavingInterestPayout::class,
        'is_auto_generate_monthly' => 'boolean',
        'monthly_due_date' => 'integer',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the saving type.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the saving accounts for the saving type.
     */
    public function savingAccounts(): HasMany
    {
        return $this->hasMany(SavingAccount::class);
    }

    /**
     * Get the saving obligations for the saving type.
     */
    public function savingObligations(): HasMany
    {
        return $this->hasMany(SavingObligation::class);
    }

    /**
     * Hapus permanen ikut menghapus rekening, tagihan, dan transaksi lewat cascade database.
     */
    public function isDeletionLocked(bool $forceDelete = false): bool
    {
        if ($forceDelete) {
            return $this->savingAccounts()->withTrashed()->exists()
                || $this->savingObligations()->withTrashed()->exists();
        }

        return $this->savingAccounts()->where('balance', '!=', 0)->exists();
    }
}
