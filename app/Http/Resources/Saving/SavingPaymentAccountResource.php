<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use App\Models\SavingAccount;
use Illuminate\Http\Request;

/**
 * @mixin SavingAccount
 */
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
