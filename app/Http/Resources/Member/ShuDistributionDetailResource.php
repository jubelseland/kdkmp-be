<?php

declare(strict_types=1);

namespace App\Http\Resources\Member;

use App\Http\Resources\ApiJsonResource;
use App\Models\ShuDistribution;
use Illuminate\Http\Request;

/**
 * @mixin ShuDistribution
 */
class ShuDistributionDetailResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'jasa_modal_amount' => (int) round((float) ($this->jasa_modal_amount ?? 0)),
            'jasa_usaha_amount' => (int) round((float) ($this->jasa_usaha_amount ?? 0)),
            'total_amount' => (int) round((float) ($this->total_amount ?? 0)),
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'notes' => $this->notes,
            'approved_at' => $this->approved_at?->toISOString(),
            'paid_at' => $this->paid_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'shu_period' => $this->whenLoaded('shuPeriod', fn () => $this->shuPeriod ? [
                'id' => $this->shuPeriod->id,
                'period_year' => $this->shuPeriod->period_year,
                'period_start_date' => $this->shuPeriod->period_start_date?->format('Y-m-d'),
                'period_end_date' => $this->shuPeriod->period_end_date?->format('Y-m-d'),
                'period_label' => $this->shuPeriod->period_label,
                'shu_amount' => (int) round((float) ($this->shuPeriod->shu_amount ?? 0)),
                'status' => $this->shuPeriod->status,
                'notes' => $this->shuPeriod->notes,
            ] : null),
        ];
    }

    private function statusLabel(): string
    {
        return match ($this->status) {
            'pending' => 'Menunggu Persetujuan',
            'approved' => 'Disetujui',
            'paid' => 'Sudah Dibayar',
            'cancelled' => 'Dibatalkan',
            default => (string) $this->status,
        };
    }
}
