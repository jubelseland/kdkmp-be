<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use App\Models\SavingAccount;
use Illuminate\Http\Request;

/**
 * @mixin SavingAccount
 */
class SavingDepositAccountResource extends ApiJsonResource
{
    public function __construct(
        $resource,
        private readonly float $expectedBalance,
        private readonly string $note,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'account_number' => $this->account_number,
            'current_balance' => (float) $this->balance,
            'expected_balance' => $this->expectedBalance,
            'note' => $this->note,
        ];
    }
}
