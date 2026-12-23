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
        'fcm_token',
        'device_type',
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

    protected static function booted(): void
    {
        // Kurir yang punya akun memakai satu nomor: nomor login.
        static::saving(function (Courier $courier): void {
            if ($courier->user_id && (! $courier->exists || $courier->isDirty(['phone', 'user_id']))) {
                $courier->phone = $courier->user()->value('phone') ?? $courier->phone;
            }
        });
    }

    public function vehicleTypeLabel(): ?string
    {
        return match ($this->vehicle_type) {
            'motorcycle' => 'Motor',
            'bicycle' => 'Sepeda',
            'car' => 'Mobil',
            default => null,
        };
    }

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

    public function wallet()
    {
        return $this->hasOne(CourierWallet::class);
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(CourierWithdrawal::class);
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(CourierBankAccount::class);
    }

    /**
     * Get primary bank account
     */
    public function primaryBankAccount()
    {
        return $this->hasOne(CourierBankAccount::class)->where('is_primary', true);
    }

    /**
     * Get or create wallet for courier
     */
    public function getOrCreateWallet(): CourierWallet
    {
        if (! $this->wallet) {
            return CourierWallet::create([
                'courier_id' => $this->id,
                'cooperative_id' => $this->cooperative_id,
                'balance' => 0,
                'total_earned' => 0,
                'total_withdrawn' => 0,
            ]);
        }

        // Update cooperative_id jika wallet sudah ada tapi cooperative_id belum di-set
        if ($this->wallet && ! $this->wallet->cooperative_id && $this->cooperative_id) {
            $this->wallet->update(['cooperative_id' => $this->cooperative_id]);
        }

        return $this->wallet;
    }
}
