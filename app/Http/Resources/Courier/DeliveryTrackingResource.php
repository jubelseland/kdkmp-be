<?php

declare(strict_types=1);

namespace App\Http\Resources\Courier;

use App\Http\Resources\ApiJsonResource;
use App\Models\DeliveryTracking;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

/**
 * @mixin DeliveryTracking
 */
class DeliveryTrackingResource extends ApiJsonResource
{
    /**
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
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
