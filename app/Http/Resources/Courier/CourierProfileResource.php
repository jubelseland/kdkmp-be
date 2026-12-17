<?php

namespace App\Http\Resources\Courier;

use App\Http\Resources\ApiJsonResource;
use App\Models\Courier;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

/**
 * @mixin Courier
 */
class CourierProfileResource extends ApiJsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'phone' => $this->phone,
            'vehicle_type' => $this->vehicle_type,
            'vehicle_type_label' => $this->vehicleTypeLabel(),
            'vehicle_brand' => $this->vehicle_brand,
            'vehicle_year' => $this->vehicle_year === null ? null : (int) $this->vehicle_year,
            'vehicle_number' => $this->vehicle_number,
            'photo' => MediaUrl::fromKey($this->photo),
            'is_active' => $this->is_active,
            'is_available' => $this->is_available,
            'total_deliveries' => $this->total_deliveries,
            'wallet' => $this->when($this->relationLoaded('wallet'), function () {
                return [
                    'balance' => (int) $this->wallet->balance,
                    'total_earned' => (int) $this->wallet->total_earned,
                    'total_withdrawn' => (int) $this->wallet->total_withdrawn,
                ];
            }),
        ];
    }
}
