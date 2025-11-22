<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CourierBankAccount extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'courier_id',
        'bank_name',
        'account_number',
        'account_holder_name',
        'is_primary',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
    ];

    /**
     * Get the courier that owns the bank account
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    /**
     * Get withdrawals using this bank account
     */
    public function withdrawals(): HasMany
    {
        return $this->hasMany(CourierWithdrawal::class, 'courier_bank_id');
    }

    /**
     * Set this bank account as primary and unset others
     */
    public function setPrimary(): void
    {
        // Unset all other primary accounts for this courier
        static::where('courier_id', $this->courier_id)
            ->where('id', '!=', $this->id)
            ->update(['is_primary' => false]);

        // Set this as primary
        $this->is_primary = true;
        $this->save();
    }
}
