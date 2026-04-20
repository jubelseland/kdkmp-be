<?php

namespace App\Http\Resources\Courier;

use App\Http\Resources\ApiJsonResource;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

class DeliveryTrackingResource extends ApiJsonResource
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
            'status' => $this->status,
            'notes' => $this->notes,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'photo' => MediaUrl::fromKey($this->photo),
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
        ];
    }
}
