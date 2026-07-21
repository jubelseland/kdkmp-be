<?php

namespace App\Http\Resources\Courier;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class CourierOrderDetailResource extends ApiJsonResource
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
            'delivery_fee' => (int) $this->delivery_fee,
            'courier_earning' => $this->when(
                $this->delivery_type === 'delivery' && $this->delivery_fee > 0,
                (int) $this->calculateCourierShare()
            ),
            'cooperative_share' => $this->when(
                $this->delivery_type === 'delivery' && $this->delivery_fee > 0,
                (int) $this->calculateCooperativeShare()
            ),
            'total_amount' => (int) $this->total_amount,
            'order_date' => $this->order_date?->toISOString(),
            'member' => $this->when($this->relationLoaded('member'), [
                'name' => $this->member->full_name,
                'phone' => $this->member->phone,
            ]),
            'pickup_address' => $this->when($this->relationLoaded('orderDetails'), function () {
                $firstDetail = $this->orderDetails->first();
                if (! $firstDetail || ! $firstDetail->store) {
                    return null;
                }
                $store = $firstDetail->store;

                return [
                    'store_id' => $store->id,
                    'store_name' => $store->name,
                    'address' => $store->address,
                    'phone' => $store->phone,
                    'latitude' => $store->latitude,
                    'longitude' => $store->longitude,
                ];
            }),
            'delivery_address' => $this->when($this->relationLoaded('deliveryAddress'), function () {
                if (! $this->deliveryAddress) {
                    return null;
                }

                return [
                    'recipient_name' => $this->deliveryAddress->recipient_name,
                    'phone' => $this->deliveryAddress->recipient_phone,
                    'full_address' => $this->deliveryAddress->full_address,
                    'latitude' => $this->deliveryAddress->latitude,
                    'longitude' => $this->deliveryAddress->longitude,
                    'notes' => $this->deliveryAddress->notes,
                ];
            }),
            'latest_tracking' => $this->when($this->relationLoaded('latestDeliveryTracking'), function () {
                if (! $this->latestDeliveryTracking) {
                    return null;
                }

                return [
                    'status' => $this->latestDeliveryTracking->status,
                    'notes' => $this->latestDeliveryTracking->notes,
                    'updated_at' => $this->latestDeliveryTracking->updated_at?->toISOString(),
                ];
            }),
            'items_count' => $this->when($this->relationLoaded('orderDetails'), function () {
                return $this->orderDetails->count();
            }),
            'payment_method' => $this->when($this->relationLoaded('paymentMethod'), function () {
                if (! $this->paymentMethod) {
                    return null;
                }

                return [
                    'id' => $this->paymentMethod->id,
                    'name' => $this->paymentMethod->name,
                    'type' => $this->paymentMethod->type,
                ];
            }),
            'is_cod' => $this->when($this->relationLoaded('paymentMethod'), function () {
                return $this->paymentMethod && $this->paymentMethod->type === 'cash';
            }),
            'confirmation_date' => $this->confirmation_date?->toISOString(),
            'delivery_date' => $this->delivery_date?->toISOString(),
            'completed_date' => $this->completed_date?->toISOString(),
            'order_notes' => $this->order_notes,
            'courier_notes' => $this->courier_notes,
            'items' => $this->when($this->relationLoaded('orderDetails'), function () {
                return $this->orderDetails->map(function ($detail) {
                    return [
                        'product_name' => $detail->product_name ?? $detail->product?->name,
                        'quantity' => $detail->quantity,
                        'product_unit' => [
                            'id' => $detail->product_unit_id,
                            'label' => $detail->unit_label,
                            'conversion_factor' => (int) ($detail->conversion_factor ?? 1),
                        ],
                        'price' => (int) $detail->unit_price,
                        'subtotal' => (int) $detail->subtotal,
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
