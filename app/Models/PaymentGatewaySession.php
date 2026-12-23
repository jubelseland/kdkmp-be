<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBuyer;
use Database\Factories\PaymentGatewaySessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PaymentGatewaySession extends Model
{
    use BelongsToBuyer;

    /** @use HasFactory<PaymentGatewaySessionFactory> */
    use HasFactory;

    use SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_INITIATING = 'initiating';

    public const STATUS_PAID = 'paid';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'cooperative_id',
        'payment_method_id',
        'member_id',
        'user_id',
        'provider',
        'channel',
        'va_strategy',
        'customer_no',
        'partner_service_id',
        'payable_type',
        'payable_id',
        'external_order_id',
        'external_trx_id',
        'create_external_id',
        'payment_request_id',
        'idempotency_key',
        'amount',
        'currency',
        'status',
        'provider_status',
        'failure_code',
        'failure_message',
        'attempt_count',
        'last_attempted_at',
        'last_inquired_at',
        'request_payload',
        'response_payload',
        'callback_payload',
        'expired_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'request_payload' => 'array',
            'response_payload' => 'array',
            'callback_payload' => 'array',
            'expired_at' => 'datetime',
            'paid_at' => 'datetime',
            'last_attempted_at' => 'datetime',
            'last_inquired_at' => 'datetime',
            'attempt_count' => 'integer',
        ];
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isInitiating(): bool
    {
        return $this->status === self::STATUS_INITIATING;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function hasPassedExpiry(int $graceSeconds = 0): bool
    {
        return $this->expired_at !== null
            && $this->expired_at->copy()->addSeconds(max(0, $graceSeconds))->isPast();
    }

    public function isPrimaryVa(): bool
    {
        return $this->va_strategy === 'primary';
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeOccupyingVirtualAccount($query)
    {
        return $query->whereIn('status', [self::STATUS_INITIATING, self::STATUS_PENDING]);
    }

    public function scopeForMember($query, int $memberId)
    {
        return $query->where('member_id', $memberId);
    }
}
