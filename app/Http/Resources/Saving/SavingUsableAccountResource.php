<?php

declare(strict_types=1);

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use App\Models\SavingAccount;
use Illuminate\Http\Request;

/**
 * Rekening simpanan yang boleh dipakai membayar. Memerlukan atribut `reserved_amount` dan `usable_amount`
 * dari `SavingBalanceUsageService`.
 *
 * @mixin SavingAccount
 */
class SavingUsableAccountResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'account_number' => $this->account_number,
            'saving_type' => [
                'id' => $this->savingType->id,
                'name' => $this->savingType->name,
                'code' => $this->savingType->code,
            ],
            'balance' => (float) $this->balance,
            'reserved_amount' => (float) $this->getAttribute('reserved_amount'),
            'usable_amount' => (float) $this->getAttribute('usable_amount'),
        ];
    }
}
