<?php

namespace App\Http\Resources\Courier;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CourierOrderResource extends JsonResource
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
            'order_number' => $this->order_number,
            'tracking_number' => $this->tracking_number,
            'status' => $this->status,
            'delivery_fee' => (float) $this->delivery_fee,
            'total_amount' => (float) $this->total_amount,
            'order_date' => $this->order_date,
            'member' => $this->when($this->relationLoaded('member'), [
                'name' => $this->member->full_name,
                'phone' => $this->member->phone,
            ]),
            'delivery_address' => $this->when($this->relationLoaded('deliveryAddress'), function () {
                if (!$this->deliveryAddress) {
                    return null;
                }
                return [
                    'recipient_name' => $this->deliveryAddress->recipient_name,
                    'phone' => $this->deliveryAddress->phone,
                    'full_address' => $this->deliveryAddress->full_address,
                    'latitude' => $this->deliveryAddress->latitude,
                    'longitude' => $this->deliveryAddress->longitude,
                ];
            }),
            'latest_tracking' => $this->when($this->relationLoaded('latestDeliveryTracking'), function () {
                if (!$this->latestDeliveryTracking) {
                    return null;
                }
                return [
                    'status' => $this->latestDeliveryTracking->status,
                    'notes' => $this->latestDeliveryTracking->notes,
                    'updated_at' => $this->latestDeliveryTracking->updated_at->format('Y-m-d H:i:s'),
                ];
            }),
            'items_count' => $this->when($this->relationLoaded('orderDetails'), function () {
                return $this->orderDetails->count();
            }),
        ];
    }
}
