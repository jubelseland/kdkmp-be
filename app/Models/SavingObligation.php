<?php

namespace App\Models;

use App\Traits\GuardsFinancialDeletion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SavingObligation extends Model
{
    use GuardsFinancialDeletion, SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'member_id',
        'saving_type_id',
        'period_year',
        'period_month',
        'obligated_amount',
        'paid_amount',
        'remaining_amount',
        'status',
        'paid_off_date',
        'is_release',
        'opening_paid_amount',
    ];

    protected $casts = [
        'period_year' => 'integer',
        'period_month' => 'integer',
        'obligated_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'opening_paid_amount' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
        'paid_off_date' => 'date',
        'is_release' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the saving obligation.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the member that owns the saving obligation.
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the saving type that owns the saving obligation.
     */
    public function savingType(): BelongsTo
    {
        return $this->belongsTo(SavingType::class);
    }

    /**
     * Get the saving transactions for the saving obligation.
     */
    public function savingTransactions(): HasMany
    {
        return $this->hasMany(SavingTransaction::class);
    }

    /**
     * Boot method untuk auto-update amounts
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($obligation) {
            // Set obligated_amount dari minimum_amount saving type
            if ($obligation->savingType) {
                $obligation->obligated_amount = $obligation->savingType->minimum_amount;
                $obligation->paid_amount = 0;
                $obligation->remaining_amount = $obligation->savingType->minimum_amount;

                // Set is_release hanya jika belum di-set
                if (! isset($obligation->is_release)) {
                    $obligation->is_release = false; // Default belum ditampilkan ke anggota
                }
            }
        });

        static::updating(function ($obligation) {
            // Update remaining_amount saat paid_amount berubah
            if ($obligation->isDirty('paid_amount')) {
                $obligation->remaining_amount = max(0, $obligation->obligated_amount - $obligation->paid_amount);

                // Don't auto-update status to 'paid' - let admin confirm first
                // Status will be updated manually when admin confirms the transaction
                if ($obligation->remaining_amount <= 0) {
                    // Keep status as 'pending' until admin confirms
                    // $obligation->status = 'paid';
                    // $obligation->paid_off_date = now();
                } else {
                    $obligation->status = 'pending';
                    $obligation->paid_off_date = null;
                }
            }
        });
    }

    /**
     * Update paid amount dari transaksi yang terkait
     */
    public function updatePaidAmount()
    {
        $totalPaid = $this->savingTransactions()
            ->where('confirmation_status', 'confirmed')
            ->whereIn('transaction_type', ['pokok', 'wajib', 'sukarela'])
            ->sum('amount');

        $totalPaid += (float) $this->opening_paid_amount;

        $this->update([
            'paid_amount' => $totalPaid,
        ]);
    }

    public function isDeletionLocked(bool $forceDelete = false): bool
    {
        return (float) $this->paid_amount > 0
            || $this->savingTransactions()->where('confirmation_status', 'pending')->exists()
            || $this->savingTransactions()->withTrashed()->where('confirmation_status', 'confirmed')->exists();
    }
}
