<?php

namespace App\Http\Resources\Courier;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CourierProfileResource extends JsonResource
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
            'vehicle_number' => $this->vehicle_number,
            'photo' => $this->photo ? asset('storage/' . $this->photo) : null,
            'is_available' => $this->is_available,
            'total_deliveries' => $this->total_deliveries,
            'wallet' => $this->when($this->relationLoaded('wallet'), function () {
                return [
                    'balance' => (float) $this->wallet->balance,
                    'total_earned' => (float) $this->wallet->total_earned,
                    'total_withdrawn' => (float) $this->wallet->total_withdrawn,
                ];
            }),
        ];
    }
}
