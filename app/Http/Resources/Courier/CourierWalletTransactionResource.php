<?php

declare(strict_types=1);

namespace App\Http\Resources\Courier;

use App\Http\Resources\ApiJsonResource;
use App\Models\CourierWalletTransaction;
use Illuminate\Http\Request;

/**
 * @mixin CourierWalletTransaction
 */
class CourierWalletTransactionResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'amount' => (int) $this->amount,
            'balance_before' => (int) $this->balance_before,
            'balance_after' => (int) $this->balance_after,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'description' => $this->description,
            'created_at' => $this->created_at?->toISOString(),
            'order' => $this->when(
                $this->reference_type === 'order' && $this->relationLoaded('referencedOrder'),
                fn () => $this->referencedOrder ? [
                    'id' => $this->referencedOrder->id,
                    'order_number' => $this->referencedOrder->order_number,
                    'delivery_fee' => (int) $this->referencedOrder->delivery_fee,
                ] : null
            ),
            'withdrawal' => $this->when(
                $this->reference_type === 'withdrawal' && $this->relationLoaded('referencedWithdrawal'),
                fn () => $this->referencedWithdrawal ? [
                    'id' => $this->referencedWithdrawal->id,
                    'withdrawal_number' => $this->referencedWithdrawal->withdrawal_number,
                    'amount' => (int) $this->referencedWithdrawal->amount,
                ] : null
            ),
        ];
    }
}
