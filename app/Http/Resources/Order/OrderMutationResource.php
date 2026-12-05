<?php

declare(strict_types=1);

namespace App\Http\Resources\Order;

use App\Http\Resources\ApiJsonResource;
use App\Models\Order;
use Illuminate\Http\Request;

/**
 * @mixin Order
 */
class OrderMutationResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Order $order */
        $order = $this->resource;

        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'cancellation_reason' => $this->when(
                $order->status === 'cancelled',
                fn () => $order->cancellation_reason,
            ),
            'completed_date' => $this->when(
                $order->status === 'completed',
                fn () => $order->completed_date?->format('Y-m-d'),
            ),
        ];
    }
}
