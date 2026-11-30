<?php

namespace App\Http\Resources\Saving;

use App\Http\Resources\ApiJsonResource;
use App\Models\SavingObligation;
use App\Support\SavingPeriodFormatter;
use Illuminate\Http\Request;

/**
 * @mixin SavingObligation
 */
class SavingObligationPaymentResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'period_display' => SavingPeriodFormatter::format((int) $this->period_year, (int) $this->period_month),
            'paid_amount' => (float) $this->paid_amount,
            'remaining_amount' => (float) $this->remaining_amount,
            'status' => $this->status,
            'paid_off_date' => $this->paid_off_date?->format('Y-m-d'),
        ];
    }
}
