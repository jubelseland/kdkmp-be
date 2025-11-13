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
}
