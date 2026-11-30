<?php

declare(strict_types=1);

namespace App\Http\Resources\Member;

use App\Http\Resources\ApiJsonResource;
use App\Models\MemberAddress;
use Illuminate\Http\Request;

/**
 * @mixin MemberAddress
 */
class MemberAddressResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'recipient_name' => $this->recipient_name,
            'recipient_phone' => $this->recipient_phone,
            'address' => $this->address,
            'province' => $this->whenLoaded('village', fn () => $this->village?->district?->regency?->province ? [
                'id' => $this->village->district->regency->province->id,
                'name' => $this->village->district->regency->province->name,
            ] : null),
            'regency' => $this->whenLoaded('village', fn () => $this->village?->district?->regency ? [
                'id' => $this->village->district->regency->id,
                'name' => $this->village->district->regency->name,
            ] : null),
            'district' => $this->whenLoaded('village', fn () => $this->village?->district ? [
                'id' => $this->village->district->id,
                'name' => $this->village->district->name,
            ] : null),
            'village' => $this->whenLoaded('village', fn () => $this->village ? [
                'id' => $this->village->id,
                'name' => $this->village->name,
            ] : null),
            'postal_code' => $this->postal_code,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'notes' => $this->notes,
            'is_primary' => $this->is_primary,
            'is_active' => $this->is_active,
            'full_address' => $this->whenLoaded('village', fn () => $this->full_address),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
