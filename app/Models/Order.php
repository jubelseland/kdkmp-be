<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Order extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'member_id',
        'order_number',
        'subtotal',
        'discount',
        'delivery_fee',
        'admin_fee',
        'total_amount',
        'delivery_type',
        'delivery_address_id',
        'prescription_file',
        'status',
        'payment_method_id',
        'transfer_proof',
        'order_notes',
        'cancellation_reason',
        'order_date',
        'confirmation_date',
        'delivery_date',
        'completed_date',
        'processed_by',
        'courier_id',
        'tracking_number',
        'courier_assigned_at',
        'courier_notes',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'admin_fee' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'order_date' => 'datetime',
        'confirmation_date' => 'datetime',
        'delivery_date' => 'datetime',
        'completed_date' => 'datetime',
        'courier_assigned_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Automatically assign a unique order number on create if not provided.
     */
    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            if (empty($order->order_number)) {
                $order->order_number = self::generateOrderNumber();
            }
            if (empty($order->order_date)) {
                $order->order_date = now();
            }
        });
    }

    /**
     * Generate a unique order number in the format ORD-YYYYMMDD-XXXX
     * where XXXX is a zero-padded sequence per day.
     */
    public static function generateOrderNumber(): string
    {
        $datePart = now()->format('Ymd');
        $prefix = 'ORD-' . $datePart . '-';

        // Start with next sequence for today
        $sequence = (int) self::whereDate('created_at', now()->toDateString())->count() + 1;

        // Ensure uniqueness with a small safety loop
        $attempts = 0;
        do {
            $seqPart = str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
            $candidate = $prefix . $seqPart;
            $exists = self::where('order_number', $candidate)->withTrashed()->exists();
            if (! $exists) {
                return $candidate;
            }
            $sequence++;
            $attempts++;
        } while ($attempts < 20);

        // Fallback to a random suffix if sequence collisions persist
        do {
            $random = strtoupper(Str::random(4));
            $candidate = $prefix . $random;
        } while (self::where('order_number', $candidate)->withTrashed()->exists());

        return $candidate;
    }

    /**
     * Get the cooperative that owns the order.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the member that owns the order.
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the delivery address for the order.
     */
    public function deliveryAddress(): BelongsTo
    {
        return $this->belongsTo(MemberAddress::class, 'delivery_address_id');
    }

    /**
     * Get the payment method for the order.
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * Get the user who processed the order.
     */
    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    public function deliveryTrackings(): HasMany
    {
        return $this->hasMany(DeliveryTracking::class);
    }

    public function latestDeliveryTracking(): HasOne
    {
        return $this->hasOne(DeliveryTracking::class)->latestOfMany();
    }

    /**
     * Get the order details for the order.
     */
    public function orderDetails(): HasMany
    {
        return $this->hasMany(OrderDetail::class);
    }

    /**
     * Scope a query to only include orders with a specific status.
     */
    public function scopeWithStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope a query to only include orders for a specific member.
     */
    public function scopeForMember($query, $memberId)
    {
        return $query->where('member_id', $memberId);
    }

    /**
     * Scope a query to only include orders for a specific cooperative.
     */
    public function scopeForCooperative($query, $cooperativeId)
    {
        return $query->where('cooperative_id', $cooperativeId);
    }

    /**
     * Get the total amount formatted as currency.
     */
    public function getTotalAmountFormattedAttribute(): string
    {
        return 'Rp ' . number_format($this->total_amount, 0, ',', '.');
    }

    /**
     * Get the subtotal formatted as currency.
     */
    public function getSubtotalFormattedAttribute(): string
    {
        return 'Rp ' . number_format($this->subtotal, 0, ',', '.');
    }

    /**
     * Get the delivery fee formatted as currency.
     */
    public function getDeliveryFeeFormattedAttribute(): string
    {
        return 'Rp ' . number_format($this->delivery_fee, 0, ',', '.');
    }

    /**
     * Check if the order is pending.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Check if the order is completed.
     */
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * Check if the order is cancelled.
     */
    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /**
     * Calculate courier's share of delivery fee based on delivery settings.
     * Returns the amount that goes to courier's wallet.
     */
    public function calculateCourierShare(): float
    {
        if ($this->delivery_fee <= 0 || $this->delivery_type !== 'delivery') {
            return 0;
        }

        $deliverySetting = \App\Models\DeliverySetting::where('cooperative_id', $this->cooperative_id)
            ->where('is_active', true)
            ->first();

        $courierSharePercentage = $deliverySetting ? (float) $deliverySetting->courier_share_percentage : 100.00;

        return ($this->delivery_fee * $courierSharePercentage) / 100;
    }

    /**
     * Calculate cooperative's share of delivery fee.
     * Returns the amount that stays with cooperative as profit.
     */
    public function calculateCooperativeShare(): float
    {
        if ($this->delivery_fee <= 0 || $this->delivery_type !== 'delivery') {
            return 0;
        }

        return $this->delivery_fee - $this->calculateCourierShare();
    }
}
