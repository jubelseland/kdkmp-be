<?php

namespace App\Models;

use App\Helpers\NumberGenerator;
use App\Models\Concerns\BelongsToBuyer;
use App\Traits\TracksGatewayCancellation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use RuntimeException;

class Order extends Model
{
    use BelongsToBuyer;
    use SoftDeletes, TracksGatewayCancellation;

    protected $fillable = [
        'cooperative_id',
        'member_id',
        'user_id',
        'order_number',
        'checkout_group',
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
        'stock_restored_at',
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
        'stock_restored_at' => 'datetime',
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
                $order->order_number = self::generateOrderNumber($order->cooperative_id);
            }
            if (empty($order->order_date)) {
                $order->order_date = now();
            }
        });

        static::updating(function (Order $order) {
            if (! $order->isDirty('status')) {
                return;
            }

            $oldStatus = (string) $order->getOriginal('status');
            $newStatus = (string) $order->status;

            // Kunci status terminal agar tidak bisa "dibuka" lagi.
            // - cancelled: tidak boleh berubah ke status lain
            // - completed: hanya boleh tetap completed atau dibatalkan (cancelled) untuk kasus koreksi admin
            if ($oldStatus === 'cancelled' && $newStatus !== 'cancelled') {
                throw new RuntimeException('Status pesanan sudah dibatalkan dan tidak bisa diubah lagi.');
            }

            if ($oldStatus === 'completed' && ! in_array($newStatus, ['completed', 'cancelled'], true)) {
                throw new RuntimeException('Status pesanan sudah selesai dan tidak bisa diubah lagi.');
            }
        });
    }

    /**
     * Generate a unique order number in the format ORD-YYYYMMDD-XXXX
     * Unique per cooperative
     */
    public static function generateOrderNumber(int $cooperativeId): string
    {
        return NumberGenerator::generateOrderNumber($cooperativeId);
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
     * Nama pemesan: anggota, atau pemilik akun untuk pelanggan umum.
     */
    public function getCustomerNameAttribute(): ?string
    {
        $this->loadMissing(['member', 'user']);

        return $this->member?->full_name ?? $this->user?->name;
    }

    public function getCustomerPhoneAttribute(): ?string
    {
        $this->loadMissing(['member', 'user']);

        return $this->member?->phone ?? $this->user?->phone;
    }

    /**
     * Akun yang menerima notifikasi pesanan.
     */
    public function recipientUser(): ?User
    {
        $this->loadMissing(['user', 'member.user']);

        return $this->user ?? $this->member?->user;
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
     * Semua pesanan dari checkout yang sama, termasuk pesanan ini.
     */
    public function checkoutOrders(): HasMany
    {
        return $this->hasMany(self::class, 'checkout_group', 'checkout_group');
    }

    /**
     * Transfer manual dan VA dibayar satu kali untuk seluruh checkout; tunai dibayar per pesanan.
     */
    public function isPaidWithCheckoutGroup(): bool
    {
        return $this->checkout_group !== null && ! $this->loadMissing('paymentMethod')->paymentMethod?->isCash();
    }

    /**
     * Ringkasan pembayaran gabungan, atau null bila pesanan ini dibayar sendiri.
     *
     * @return array{order_numbers: list<string>, total_amount: float}|null
     */
    public function checkoutSummary(): ?array
    {
        if (! $this->isPaidWithCheckoutGroup()) {
            return null;
        }

        $orders = $this->checkoutOrders()->where('status', '!=', 'cancelled')->orderBy('id')->get();

        if ($orders->count() < 2) {
            return null;
        }

        return [
            'order_numbers' => $orders->pluck('order_number')->all(),
            'total_amount' => (float) $orders->sum('total_amount'),
        ];
    }

    /**
     * Pesanan lain yang harus ikut dibatalkan atau dikonfirmasi bersama pesanan ini,
     * yaitu selama pembayaran gabungannya belum diverifikasi. Panggil di dalam transaksi.
     *
     * @return Collection<int, self>
     */
    public function unverifiedCheckoutSiblings(): Collection
    {
        if ($this->status !== 'pending' || ! $this->isPaidWithCheckoutGroup()) {
            return new Collection;
        }

        $orders = $this->checkoutOrders()->lockForUpdate()->get();

        if ($orders->contains(fn (self $order): bool => ! in_array($order->status, ['pending', 'cancelled'], true))) {
            return new Collection;
        }

        return $orders->where('status', 'pending')->where('id', '!=', $this->id)->values();
    }

    /**
     * VA pesanan ini (atau pesanan lain dalam checkout yang sama) masih menunggu pembayaran.
     */
    public function hasLiveVirtualAccount(): bool
    {
        $orderIds = $this->checkout_group ? $this->checkoutOrders()->pluck('id') : [$this->id];

        return PaymentGatewaySession::query()
            ->where('payable_type', $this->getMorphClass())
            ->whereIn('payable_id', $orderIds)
            ->whereIn('status', [PaymentGatewaySession::STATUS_INITIATING, PaymentGatewaySession::STATUS_PENDING])
            ->exists();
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
        return 'Rp '.number_format($this->total_amount, 0, ',', '.');
    }

    /**
     * Get the subtotal formatted as currency.
     */
    public function getSubtotalFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->subtotal, 0, ',', '.');
    }

    /**
     * Get the delivery fee formatted as currency.
     */
    public function getDeliveryFeeFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->delivery_fee, 0, ',', '.');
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

        $deliverySetting = DeliverySetting::where('cooperative_id', $this->cooperative_id)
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
