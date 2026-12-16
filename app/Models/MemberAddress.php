<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBuyer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MemberAddress extends Model
{
    use BelongsToBuyer;
    use SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (MemberAddress $memberAddress) {
            if (! empty($memberAddress->village_id)) {
                return;
            }

            $owner = $memberAddress->member_id
                ? Member::with('cooperative')->find($memberAddress->member_id)
                : User::with('cooperative')->find($memberAddress->user_id);
            if ($owner?->cooperative?->village_id) {
                $memberAddress->village_id = $owner->cooperative->village_id;
            }
        });
    }

    protected $fillable = [
        'member_id',
        'user_id',
        'label',
        'recipient_name',
        'recipient_phone',
        'address',
        'village_id',
        'postal_code',
        'latitude',
        'longitude',
        'notes',
        'is_primary',
        'is_active',
    ];

    protected $casts = [
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'is_primary' => 'boolean',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the address through member.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class, 'cooperative_id', 'id')
            ->through('member');
    }

    /**
     * Get the cooperative through member relationship.
     */
    public function getCooperativeAttribute()
    {
        return $this->member?->cooperative ?? $this->user?->cooperative;
    }

    /**
     * Get the member that owns the address.
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the village for the address.
     */
    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class);
    }

    /**
     * Get the orders for the address.
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'delivery_address_id');
    }

    /**
     * Scope a query to only include active addresses.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to only include primary addresses.
     */
    public function scopePrimary($query)
    {
        return $query->where('is_primary', true);
    }

    /**
     * Scope a query to only include addresses for a specific member.
     */
    public function scopeForMember($query, $memberId)
    {
        return $query->where('member_id', $memberId);
    }

    /**
     * Get the full address with village information.
     */
    public function getFullAddressAttribute(): string
    {
        $village = $this->village ? $this->village->name : '';
        $postalCode = $this->postal_code ? " {$this->postal_code}" : '';
        $notes = $this->notes ? " ({$this->notes})" : '';

        return "{$this->address}, {$village}{$postalCode}{$notes}";
    }

    /**
     * Get the coordinates as an array.
     */
    public function getCoordinatesAttribute(): array
    {
        return [
            'lat' => $this->latitude,
            'lng' => $this->longitude,
        ];
    }
}
