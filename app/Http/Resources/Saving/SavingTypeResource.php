<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class SavingTypeResource extends ApiJsonResource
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
            'name' => $this->name,
            'code' => $this->code,
            'minimum_amount' => (float) $this->minimum_amount,
            'is_mandatory' => $this->is_mandatory,
            'is_withdrawable' => $this->is_withdrawable,
            'is_auto_generate_monthly' => $this->is_auto_generate_monthly,
            'monthly_due_date' => $this->monthly_due_date,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
        ];
    }
}
