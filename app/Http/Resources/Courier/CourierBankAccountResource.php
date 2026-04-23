<?php

namespace App\Http\Resources\Courier;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class CourierBankAccountResource extends ApiJsonResource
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
            'bank_name' => $this->bank_name,
            'account_number' => $this->account_number,
            'account_holder_name' => $this->account_holder_name,
            'is_primary' => $this->is_primary,
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
        ];
    }
}
