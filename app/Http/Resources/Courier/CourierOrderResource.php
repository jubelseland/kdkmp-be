<?php

declare(strict_types=1);

namespace App\Http\Resources\Courier;

use App\Http\Resources\ApiJsonResource;
use App\Models\Order;
use Illuminate\Http\Request;

/**
 * @mixin Order
 */
class CourierOrderResource extends ApiJsonResource
{
    /**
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
                fn () => (int) $this->calculateCourierShare()
            ),
            'cooperative_share' => $this->when(
                $this->delivery_type === 'delivery' && $this->delivery_fee > 0,
                fn () => (int) $this->calculateCooperativeShare()
            ),
            'total_amount' => (int) $this->total_amount,
            'order_date' => $this->order_date?->toISOString(),
            'member' => $this->whenLoaded('member', fn () => $this->member ? [
                'name' => $this->member->full_name,
                'phone' => $this->member->phone,
            ] : null),
            'pickup_address' => $this->whenLoaded('orderDetails', function () {
                $firstDetail = $this->orderDetails->first();
                if (! $firstDetail || ! $firstDetail->relationLoaded('store') || ! $firstDetail->store) {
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
            'delivery_address' => $this->whenLoaded('deliveryAddress', fn () => $this->deliveryAddress ? [
                'recipient_name' => $this->deliveryAddress->recipient_name,
                'phone' => $this->deliveryAddress->recipient_phone,
                'full_address' => $this->deliveryAddress->full_address,
                'latitude' => $this->deliveryAddress->latitude,
                'longitude' => $this->deliveryAddress->longitude,
            ] : null),
            'latest_tracking' => $this->whenLoaded('latestDeliveryTracking', fn () => $this->latestDeliveryTracking ? [
                'status' => $this->latestDeliveryTracking->status,
                'notes' => $this->latestDeliveryTracking->notes,
                'updated_at' => $this->latestDeliveryTracking->updated_at?->toISOString(),
            ] : null),
            'items_count' => $this->whenLoaded('orderDetails', fn () => $this->orderDetails->count()),
            'payment_method' => $this->whenLoaded('paymentMethod', fn () => $this->paymentMethod ? [
                'id' => $this->paymentMethod->id,
                'name' => $this->paymentMethod->name,
                'type' => $this->paymentMethod->type,
            ] : null),
            'is_cod' => $this->whenLoaded('paymentMethod', fn () => $this->paymentMethod?->type === 'cash'),
        ];
    }
}
