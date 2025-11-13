<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Courier extends Model
{
  use SoftDeletes;

  protected $fillable = [
    'cooperative_id',
    'code',
    'name',
    'user_id',
    'nik',
    'phone',
    'vehicle_type',
    'vehicle_number',
    'vehicle_brand',
    'vehicle_year',
    'photo',
    'ktp',
    'is_available',
    'total_deliveries',
    'is_active',
  ];

  protected $casts = [
    'is_available' => 'boolean',
    'is_active' => 'boolean',
    'total_deliveries' => 'integer',
    'created_at' => 'datetime',
    'updated_at' => 'datetime',
    'deleted_at' => 'datetime',
  ];

  public function cooperative(): BelongsTo
  {
    return $this->belongsTo(Cooperative::class);
  }

  public function user(): BelongsTo
  {
    return $this->belongsTo(User::class);
  }

  public function orders(): HasMany
  {
    return $this->hasMany(Order::class);
  }

  public function deliveryTrackings(): HasMany
  {
    return $this->hasMany(DeliveryTracking::class);
  }
}
