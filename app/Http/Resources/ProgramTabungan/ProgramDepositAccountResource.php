<?php

namespace App\Http\Resources\ProgramTabungan;

use App\Http\Resources\ApiJsonResource;
use App\Models\ProgramAccount;
use Illuminate\Http\Request;

/**
 * @mixin ProgramAccount
 */
class ProgramDepositAccountResource extends ApiJsonResource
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
