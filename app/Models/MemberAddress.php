<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MemberAddress extends Model
{
    use SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (MemberAddress $memberAddress) {
            // Auto-fill village_id from cooperative's village if not provided
            if (empty($memberAddress->village_id) && $memberAddress->member_id) {
                $member = Member::with('cooperative')->find($memberAddress->member_id);
                if ($member && $member->cooperative && $member->cooperative->village_id) {
                    $memberAddress->village_id = $member->cooperative->village_id;
                } else {
                    // Fallback: use the first village if cooperative doesn't have village_id
                    $firstVillage = Village::first();
                    if ($firstVillage) {
                        $memberAddress->village_id = $firstVillage->id;
                    }
                }
            }
        });
    }

    protected $fillable = [
        'member_id',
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
        return $this->member->cooperative;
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
