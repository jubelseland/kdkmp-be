<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentGatewayCallbackEvent extends Model
{
    /** Pembayaran diterima BTN tetapi belum bisa di-settle otomatis; menunggu keputusan admin. */
    public const REVIEW_PENDING = 'pending';

    /** Admin mengaktifkan ulang transaksi dan men-settle pembayaran. */
    public const REVIEW_SETTLED = 'settled';

    /** Dana dikembalikan ke anggota di luar sistem. */
    public const REVIEW_REFUNDED = 'refunded';

    /** Ditutup tanpa tindakan (mis. sudah ditangani lewat transaksi lain). */
    public const REVIEW_DISMISSED = 'dismissed';

    protected $fillable = [
        'cooperative_id',
        'provider',
        'payment_request_id',
        'external_trx_id',
        'payment_gateway_session_id',
        'payload',
        'review_status',
        'review_reason',
        'review_notes',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(PaymentGatewaySession::class, 'payment_gateway_session_id');
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function needsReview(): bool
    {
        return $this->review_status === self::REVIEW_PENDING;
    }

    public function scopeNeedsReview(Builder $query): Builder
    {
        return $query->where('review_status', self::REVIEW_PENDING);
    }
}
