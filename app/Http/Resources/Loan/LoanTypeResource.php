<?php

namespace App\Http\Resources\Loan;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class LoanTypeResource extends ApiJsonResource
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
            'min_amount' => (float) $this->min_amount,
            'max_amount' => (float) $this->max_amount,
            'interest_rate' => round((float) $this->interest_rate / 100, 4),
            'interest_rate_percentage' => (float) $this->interest_rate,
            'admin_fee' => (float) $this->admin_fee,
            'penalty_rate' => round((float) $this->penalty_rate / 100, 4),
            'penalty_rate_percentage' => (float) $this->penalty_rate,
            'required_documents' => $this->required_documents ?? [],
            'description' => $this->description,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
        ];
    }
}
