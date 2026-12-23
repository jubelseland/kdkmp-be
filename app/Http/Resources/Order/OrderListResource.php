<?php

namespace App\Http\Resources\Order;

use App\Http\Resources\ApiJsonResource;
use App\Models\Order;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

/**
 * @mixin Order
 */
class OrderListResource extends ApiJsonResource
{
    private const SUMMARY_NAME_LIMIT = 2;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $productTypes = $this->whenLoaded('orderDetails', function () {
            return $this->orderDetails
                ->map(fn ($detail) => $detail->product?->type)
                ->filter()
                ->unique()
                ->values()
                ->all();
        }, []);

        $itemsSummary = $this->whenLoaded('orderDetails', fn (): ?string => $this->itemsSummary(), null);

        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'checkout_group' => $this->checkout_group,
            'status' => $this->status,
            'delivery_type' => $this->delivery_type,
            'total_amount' => (float) $this->total_amount,
            'product_types' => $productTypes,
            'items_summary' => $itemsSummary,
            'tracking_number' => $this->tracking_number,
            'courier' => $this->whenLoaded('courier', fn () => $this->courier ? [
                'id' => $this->courier->id,
                'name' => $this->courier->name,
                'phone' => $this->courier->phone,
            ] : null),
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
            'delivery_address' => $this->whenLoaded('deliveryAddress', fn () => $this->deliveryAddress ? [
                'id' => $this->deliveryAddress->id,
                'label' => $this->deliveryAddress->label,
                'address' => $this->deliveryAddress->address,
                'village' => $this->deliveryAddress->relationLoaded('village') && $this->deliveryAddress->village
                    ? $this->deliveryAddress->village->name
                    : null,
            ] : null),
            'payment_method' => $this->whenLoaded('paymentMethod', fn () => $this->paymentMethod ? [
                'id' => $this->paymentMethod->id,
                'name' => $this->paymentMethod->name,
            ] : null),
            'order_date' => $this->order_date?->format('Y-m-d'),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    /**
     * Ringkasan nama produk untuk kartu pesanan, mis. "Beras Premium, Minyak Sania +2".
     */
    private function itemsSummary(): ?string
    {
        $productNames = $this->orderDetails
            ->map(fn ($detail): ?string => $detail->product_name ?: $detail->product?->name)
            ->filter()
            ->unique()
            ->values();

        if ($productNames->isEmpty()) {
            return null;
        }

        $summary = $productNames->take(self::SUMMARY_NAME_LIMIT)->implode(', ');
        $remainingCount = $productNames->count() - self::SUMMARY_NAME_LIMIT;

        return $remainingCount > 0 ? "{$summary} +{$remainingCount}" : $summary;
    }
}
