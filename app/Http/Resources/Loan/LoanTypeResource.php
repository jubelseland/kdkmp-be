<?php

declare(strict_types=1);

namespace App\Http\Resources\Loan;

use App\Http\Resources\ApiJsonResource;
use App\Models\LoanType;
use Illuminate\Http\Request;

/**
 * @mixin LoanType
 */
class LoanTypeResource extends ApiJsonResource
{
    /**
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
            'min_term_months' => $this->min_term_months,
            'max_term_months' => $this->max_term_months,
            'max_savings_multiplier' => $this->max_savings_multiplier !== null ? (float) $this->max_savings_multiplier : null,
            'interest_rate' => round((float) $this->interest_rate / 100, 4),
            'interest_rate_percentage' => (float) $this->interest_rate,
            'admin_fee' => (float) $this->admin_fee,
            'admin_fee_type' => (string) ($this->admin_fee_type ?? 'nominal'),
            'penalty_rate' => round((float) $this->penalty_rate / 100, 4),
            'penalty_rate_percentage' => (float) $this->penalty_rate,
            'required_documents' => $this->required_documents ?? [],
            'description' => $this->description,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
