<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryTracking extends Model
{
    protected $fillable = [
        'order_id',
        'courier_id',
        'status',
        'latitude',
        'longitude',
        'notes',
        'photo',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public const STATUS_ASSIGNED = 'assigned';

    public const STATUS_PICKED_UP = 'picked_up';

    public const STATUS_ON_THE_WAY = 'on_the_way';

    public const STATUS_ARRIVED = 'arrived';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_ON_HOLD = 'on_hold';

    public static function statuses(): array
    {
        return [
            self::STATUS_ASSIGNED,
            self::STATUS_PICKED_UP,
            self::STATUS_ON_THE_WAY,
            self::STATUS_ARRIVED,
            self::STATUS_DELIVERED,
            self::STATUS_ON_HOLD,
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    /**
     * Get the valid next statuses based on current status
     */
    public static function getValidNextStatuses(?string $currentStatus = null, ?int $orderId = null): array
    {
        $statusSequence = [
            self::STATUS_ASSIGNED => [self::STATUS_PICKED_UP],
            self::STATUS_PICKED_UP => [self::STATUS_ON_THE_WAY, self::STATUS_ON_HOLD],
            self::STATUS_ON_THE_WAY => [self::STATUS_ARRIVED, self::STATUS_ON_HOLD],
            self::STATUS_ARRIVED => [self::STATUS_DELIVERED, self::STATUS_ON_HOLD],
            self::STATUS_DELIVERED => [], // Tidak ada status setelah delivered
            self::STATUS_ON_HOLD => [], // Akan di-handle khusus di isValidStatusTransition
        ];

        if ($currentStatus === null) {
            // Jika belum ada status, bisa mulai dari picked_up (setelah assigned)
            return [self::STATUS_PICKED_UP];
        }

        // Untuk on_hold, kita perlu cek status aktif sebelumnya
        if ($currentStatus === self::STATUS_ON_HOLD && $orderId !== null) {
            $lastActiveStatus = self::getLastActiveStatusForOrder($orderId);
            if ($lastActiveStatus) {
                // Resume ke status berikutnya yang valid dari status aktif sebelumnya
                return self::getValidNextStatuses($lastActiveStatus);
            }
        }

        return $statusSequence[$currentStatus] ?? [];
    }

    /**
     * Get the last active status (non-on_hold) for an order
     */
    public static function getLastActiveStatusForOrder(int $orderId): ?string
    {
        $lastActiveTracking = self::where('order_id', $orderId)
            ->where('status', '!=', self::STATUS_ON_HOLD)
            ->orderBy('created_at', 'desc')
            ->first();

        return $lastActiveTracking?->status;
    }

    /**
     * Check if a status transition is valid
     */
    public static function isValidStatusTransition(?string $currentStatus, string $newStatus, ?int $orderId = null): bool
    {
        // Jika dari on_hold, perlu cek status aktif sebelumnya
        if ($currentStatus === self::STATUS_ON_HOLD && $orderId !== null) {
            $lastActiveStatus = self::getLastActiveStatusForOrder($orderId);
            if ($lastActiveStatus) {
                // Resume: bisa kembali ke status aktif sebelumnya atau lanjut ke next
                $validNextFromLastActive = self::getValidNextStatuses($lastActiveStatus);
                // Resume juga bisa kembali ke status aktif sebelumnya (kecuali jika itu delivered)
                if ($lastActiveStatus !== self::STATUS_DELIVERED) {
                    $validNextFromLastActive[] = $lastActiveStatus;
                }

                return in_array($newStatus, $validNextFromLastActive, true);
            }

            return false;
        }

        $validNextStatuses = self::getValidNextStatuses($currentStatus);

        return in_array($newStatus, $validNextStatuses, true);
    }

    /**
     * Check if photo is required for a status
     */
    public static function isPhotoRequired(string $status): bool
    {
        return in_array($status, [
            self::STATUS_PICKED_UP,
            self::STATUS_DELIVERED,
        ], true);
    }

    /**
     * Get latest tracking status for an order
     */
    public static function getLatestStatusForOrder(int $orderId): ?string
    {
        $latestTracking = self::where('order_id', $orderId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        return $latestTracking?->status;
    }

    /**
     * Get default notes based on status
     * Note: Untuk on_hold, notes bisa diisi manual oleh kurir
     */
    public static function getDefaultNotesForStatus(string $status): string
    {
        return match ($status) {
            self::STATUS_PICKED_UP => 'Paket telah diambil dari toko',
            self::STATUS_ON_THE_WAY => 'Kurir sedang dalam perjalanan menuju lokasi tujuan',
            self::STATUS_ARRIVED => 'Kurir telah sampai di lokasi tujuan',
            self::STATUS_DELIVERED => 'Paket telah diterima oleh penerima',
            self::STATUS_ON_HOLD => 'Pengiriman ditunda sementara', // Bisa di-override dengan notes manual
            default => 'Status pengiriman diupdate',
        };
    }

    /**
     * Get status label in Indonesian
     */
    public static array $STATUS_LABELS = [
        self::STATUS_ASSIGNED => 'Ditugaskan',
        self::STATUS_PICKED_UP => 'Paket Diambil',
        self::STATUS_ON_THE_WAY => 'Dalam Perjalanan',
        self::STATUS_ARRIVED => 'Telah Sampai',
        self::STATUS_DELIVERED => 'Terkirim',
        self::STATUS_ON_HOLD => 'Ditunda',
    ];
}
