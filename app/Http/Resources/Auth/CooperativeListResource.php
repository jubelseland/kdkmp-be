<?php

declare(strict_types=1);

namespace App\Http\Resources\Auth;

use App\Http\Resources\ApiJsonResource;
use App\Models\Cooperative;
use Illuminate\Http\Request;

/**
 * @mixin Cooperative
 */
class CooperativeListResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'legal_number' => $this->legal_number,
            'address' => $this->address,
            'phone' => $this->phone,
            'email' => $this->email,
            'village_id' => $this->village_id,
            'type' => $this->type,
        ];
    }
}
