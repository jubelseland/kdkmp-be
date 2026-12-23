<?php

namespace App\Http\Resources\Order;

use App\Http\Resources\ApiJsonResource;
use App\Models\Order;
use App\Support\MediaUrl;
use App\Support\OrderStoreGrouping;
use Illuminate\Http\Request;

/**
 * @mixin Order
 */
class OrderShowResource extends ApiJsonResource
{
    public function __construct(
        $resource,
        private readonly bool $detailed = true,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $trackingHistory = $this->when(
            $this->detailed && $this->relationLoaded('deliveryTrackings'),
            fn () => $this->deliveryTrackings
                ->map(fn ($tracking) => [
                    'id' => $tracking->id,
                    'status' => $tracking->status,
                    'notes' => $tracking->notes,
                    'latitude' => $tracking->latitude,
                    'longitude' => $tracking->longitude,
                    'photo' => $tracking->photo ? MediaUrl::fromKey($tracking->photo) : null,
                    'created_at' => $tracking->created_at?->toISOString(),
                    'updated_at' => $tracking->updated_at?->toISOString(),
                ])
                ->sortBy('created_at')
                ->values(),
        );

        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'checkout_group' => $this->checkout_group,
            'status' => $this->status,
            'delivery_type' => $this->delivery_type,
            'subtotal' => (float) $this->subtotal,
            'discount' => (float) $this->discount,
            'delivery_fee' => (float) $this->delivery_fee,
            'admin_fee' => (float) $this->admin_fee,
            'total_amount' => (float) $this->total_amount,
            'tracking_number' => $this->tracking_number,
            'courier' => $this->whenLoaded('courier', fn () => $this->courier ? [
                'id' => $this->courier->id,
                'name' => $this->courier->name,
                'phone' => $this->courier->phone,
                'photo_url' => MediaUrl::fromKey($this->courier->photo),
                'vehicle_type' => $this->courier->vehicle_type,
                'vehicle_type_label' => $this->courier->vehicleTypeLabel(),
                'vehicle_brand' => $this->courier->vehicle_brand,
                'vehicle_number' => $this->courier->vehicle_number,
            ] : null),
            'courier_assigned_at' => $this->detailed ? $this->courier_assigned_at?->toISOString() : null,
            'courier_notes' => $this->detailed ? $this->courier_notes : null,
            'latest_tracking' => $this->whenLoaded('latestDeliveryTracking', fn () => $this->latestDeliveryTracking ? [
                'status' => $this->latestDeliveryTracking->status,
                'notes' => $this->latestDeliveryTracking->notes,
                'latitude' => $this->latestDeliveryTracking->latitude,
                'longitude' => $this->latestDeliveryTracking->longitude,
                'photo' => $this->latestDeliveryTracking->photo
                    ? MediaUrl::fromKey($this->latestDeliveryTracking->photo)
                    : null,
                'updated_at' => $this->latestDeliveryTracking->updated_at?->toISOString(),
            ] : null),
            'tracking_history' => $trackingHistory,
            'delivery_address' => $this->whenLoaded('deliveryAddress', fn () => $this->deliveryAddress ? [
                'id' => $this->deliveryAddress->id,
                'label' => $this->deliveryAddress->label,
                'recipient_name' => $this->deliveryAddress->recipient_name,
                'recipient_phone' => $this->deliveryAddress->recipient_phone,
                'address' => $this->deliveryAddress->address,
                'village' => $this->deliveryAddress->relationLoaded('village') && $this->deliveryAddress->village
                    ? $this->deliveryAddress->village->name
                    : null,
                'postal_code' => $this->deliveryAddress->postal_code,
            ] : null),
            'payment_method' => $this->whenLoaded('paymentMethod', fn () => $this->paymentMethod ? [
                'id' => $this->paymentMethod->id,
                'name' => $this->paymentMethod->name,
                'type' => $this->paymentMethod->type,
            ] : null),
            'prescription_file' => $this->prescription_file ? MediaUrl::fromKey($this->prescription_file) : null,
            'transfer_proof' => $this->transfer_proof ? MediaUrl::fromKey($this->transfer_proof) : null,
            'order_notes' => $this->order_notes,
            'cancellation_reason' => $this->detailed ? $this->cancellation_reason : null,
            'order_date' => $this->order_date?->format('Y-m-d'),
            'confirmation_date' => $this->detailed && $this->confirmation_date
                ? $this->confirmation_date->format('Y-m-d')
                : null,
            'delivery_date' => $this->detailed && $this->delivery_date
                ? $this->delivery_date->format('Y-m-d')
                : null,
            'completed_date' => $this->detailed && $this->completed_date
                ? $this->completed_date->format('Y-m-d')
                : null,
            'stores' => $this->whenLoaded('orderDetails', fn () => OrderStoreGrouping::groupedStores($this->resource, $this->detailed)),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->detailed ? $this->updated_at?->toISOString() : null,
        ];
    }
}
