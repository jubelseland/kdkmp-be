<?php

namespace App\Http\Resources\Courier;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CourierOrderDetailResource extends JsonResource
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
            'order_notes' => $this->order_notes,
            'courier_notes' => $this->courier_notes,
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
                    'notes' => $this->deliveryAddress->notes,
                ];
            }),
            'items' => $this->when($this->relationLoaded('orderDetails'), function () {
                return $this->orderDetails->map(function ($detail) {
                    return [
                        'product_name' => $detail->product->name,
                        'quantity' => $detail->quantity,
                        'price' => (float) $detail->price,
                        'subtotal' => (float) $detail->subtotal,
                    ];
                });
            }),
            'tracking_history' => $this->when(
                $this->relationLoaded('deliveryTrackings'),
                function () {
                    return DeliveryTrackingResource::collection(
                        $this->deliveryTrackings->sortBy('created_at')->values()
                    );
                }
            ),
        ];
    }
}
