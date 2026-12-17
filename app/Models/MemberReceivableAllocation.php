<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bagian pembayaran yang melunasi satu tagihan. Alokasi yang dilepas (pembayaran dibatalkan, tagihan
 * diretur) diberi released_at, tidak dihapus.
 */
class MemberReceivableAllocation extends Model
{
    protected $fillable = [
        'member_receivable_payment_id',
        'member_receivable_id',
        'amount',
        'released_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'released_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('released_at');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(MemberReceivablePayment::class, 'member_receivable_payment_id');
    }

    public function receivable(): BelongsTo
    {
        return $this->belongsTo(MemberReceivable::class, 'member_receivable_id');
    }
}
