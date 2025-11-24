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

  public static function statuses(): array
  {
    return [
      self::STATUS_ASSIGNED,
      self::STATUS_PICKED_UP,
      self::STATUS_ON_THE_WAY,
      self::STATUS_ARRIVED,
      self::STATUS_DELIVERED,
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
  public static function getValidNextStatuses(?string $currentStatus = null): array
  {
    $statusSequence = [
      self::STATUS_ASSIGNED => [self::STATUS_PICKED_UP],
      self::STATUS_PICKED_UP => [self::STATUS_ON_THE_WAY],
      self::STATUS_ON_THE_WAY => [self::STATUS_ARRIVED],
      self::STATUS_ARRIVED => [self::STATUS_DELIVERED],
      self::STATUS_DELIVERED => [], // Tidak ada status setelah delivered
    ];

    if ($currentStatus === null) {
      // Jika belum ada status, bisa mulai dari picked_up (setelah assigned)
      return [self::STATUS_PICKED_UP];
    }

    return $statusSequence[$currentStatus] ?? [];
  }

  /**
   * Check if a status transition is valid
   */
  public static function isValidStatusTransition(?string $currentStatus, string $newStatus): bool
  {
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
      ->orderBy('created_at', 'desc')
      ->first();

    return $latestTracking?->status;
  }

  /**
   * Get default notes based on status
   */
  public static function getDefaultNotesForStatus(string $status): string
  {
    return match ($status) {
      self::STATUS_PICKED_UP => 'Paket telah diambil dari toko',
      self::STATUS_ON_THE_WAY => 'Kurir sedang dalam perjalanan menuju lokasi tujuan',
      self::STATUS_ARRIVED => 'Kurir telah sampai di lokasi tujuan',
      self::STATUS_DELIVERED => 'Paket telah diterima oleh penerima',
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
  ];
}
