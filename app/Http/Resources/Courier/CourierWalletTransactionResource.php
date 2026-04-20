<?php

namespace App\Http\Resources\Courier;

use App\Http\Resources\ApiJsonResource;
use App\Models\CourierWithdrawal;
use App\Models\Order;
use Illuminate\Http\Request;

class CourierWalletTransactionResource extends ApiJsonResource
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
            'type' => $this->type, // 'credit' or 'debit'
            'amount' => (int) $this->amount,
            'balance_before' => (int) $this->balance_before,
            'balance_after' => (int) $this->balance_after,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'description' => $this->description,
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'order' => $this->when(
                $this->reference_type === 'order' && $this->reference_id,
                function () {
                    // Load order jika belum loaded
                    $order = Order::find($this->reference_id);

                    return $order ? [
                        'id' => $order->id,
                        'order_number' => $order->order_number,
                        'delivery_fee' => (int) $order->delivery_fee,
                    ] : null;
                }
            ),
            'withdrawal' => $this->when(
                $this->reference_type === 'withdrawal' && $this->reference_id,
                function () {
                    // Load withdrawal jika belum loaded
                    $withdrawal = CourierWithdrawal::find($this->reference_id);

                    return $withdrawal ? [
                        'id' => $withdrawal->id,
                        'withdrawal_number' => $withdrawal->withdrawal_number,
                        'amount' => (int) $withdrawal->amount,
                    ] : null;
                }
            ),
        ];
    }
}
