<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class SavingPaymentAccountResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'account_number' => $this->account_number,
            'current_balance' => (float) $this->balance,
            'note' => 'Balance akan diupdate setelah admin mengkonfirmasi transaksi',
        ];
    }
}
