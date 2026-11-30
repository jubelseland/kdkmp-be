<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use App\Models\SavingObligation;
use App\Support\SavingPeriodFormatter;
use Illuminate\Http\Request;

/**
 * @mixin SavingObligation
 */
class SavingObligationListResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'period_year' => $this->period_year,
            'period_month' => $this->period_month,
            'period_display' => SavingPeriodFormatter::format((int) $this->period_year, (int) $this->period_month),
            'obligated_amount' => (float) $this->obligated_amount,
            'paid_amount' => (float) $this->paid_amount,
            'remaining_amount' => (float) $this->remaining_amount,
            'status' => $this->status,
            'paid_off_date' => $this->paid_off_date?->format('Y-m-d'),
            'saving_type' => $this->whenLoaded('savingType', fn () => [
                'id' => $this->savingType->id,
                'name' => $this->savingType->name,
                'code' => $this->savingType->code,
                'description' => $this->savingType->description,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
