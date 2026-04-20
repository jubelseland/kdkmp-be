<?php

namespace App\Http\Resources\Order;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class OrderResource extends ApiJsonResource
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
            'subtotal' => (float) $this->subtotal,
            'discount' => (float) $this->discount,
            'delivery_fee' => (float) $this->delivery_fee,
            'admin_fee' => (float) $this->admin_fee,
            'total_amount' => (float) $this->total_amount,
            'delivery_type' => $this->delivery_type,
            'prescription_file' => $this->prescription_file,
            'status' => $this->status,
            'transfer_proof' => $this->transfer_proof,
            'order_notes' => $this->order_notes,
            'cancellation_reason' => $this->cancellation_reason,
            'order_date' => $this->order_date?->format('Y-m-d'),
            'confirmation_date' => $this->confirmation_date?->format('Y-m-d'),
            'delivery_date' => $this->delivery_date?->format('Y-m-d'),
            'completed_date' => $this->completed_date?->format('Y-m-d'),
            'member' => $this->when($this->relationLoaded('member'), [
                'id' => $this->member->id,
                'member_number' => $this->member->member_number,
                'full_name' => $this->member->full_name,
                'phone' => $this->member->phone,
            ]),
            'delivery_address' => $this->when($this->relationLoaded('deliveryAddress'), [
                'id' => $this->deliveryAddress->id,
                'label' => $this->deliveryAddress->label,
                'recipient_name' => $this->deliveryAddress->recipient_name,
                'phone' => $this->deliveryAddress->phone,
                'address' => $this->deliveryAddress->address,
                'village' => $this->deliveryAddress->village ? [
                    'id' => $this->deliveryAddress->village->id,
                    'name' => $this->deliveryAddress->village->name,
                ] : null,
            ]),
            'payment_method' => $this->when($this->relationLoaded('paymentMethod'), [
                'id' => $this->paymentMethod->id,
                'name' => $this->paymentMethod->name,
                'type' => $this->paymentMethod->type,
            ]),
            'order_details' => OrderDetailResource::collection($this->whenLoaded('orderDetails')),
            'processed_by' => $this->when($this->relationLoaded('processedBy'), [
                'id' => $this->processedBy->id,
                'name' => $this->processedBy->name,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
