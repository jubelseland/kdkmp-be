<?php

declare(strict_types=1);

namespace App\Http\Resources\Member;

use App\Http\Resources\ApiJsonResource;
use App\Models\MemberBankAccount;
use Illuminate\Http\Request;

/**
 * @mixin MemberBankAccount
 */
class MemberBankAccountResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bank_name' => $this->bank_name,
            'account_number' => $this->account_number,
            'account_holder_name' => $this->account_holder_name,
            'is_active' => $this->is_active,
            'is_primary' => $this->is_primary,
            'description' => $this->description,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
