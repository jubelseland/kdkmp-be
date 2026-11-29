<?php

namespace App\Http\Resources\Courier;

use App\Http\Resources\ApiJsonResource;
use App\Models\CourierWallet;
use Illuminate\Http\Request;

/**
 * @mixin CourierWallet
 */
class CourierWalletResource extends ApiJsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'balance' => (int) $this->balance,
            'available_balance' => (int) $this->getAvailableBalance(),
            'pending_withdrawals' => (int) $this->getPendingWithdrawalsTotal(),
            'total_earned' => (int) $this->total_earned,
            'total_withdrawn' => (int) $this->total_withdrawn,
        ];
    }
}
