<?php

namespace App\Http\Resources\Member;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class ShuDistributionResource extends ApiJsonResource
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
            'jasa_modal_amount' => (int) round($this->jasa_modal_amount ?? 0),
            'jasa_usaha_amount' => (int) round($this->jasa_usaha_amount ?? 0),
            'total_amount' => (int) round($this->total_amount ?? 0),
            'status' => $this->status,
            'status_label' => $this->getStatusLabel(),
            'notes' => $this->notes,
            'approved_at' => $this->approved_at?->toISOString(),
            'paid_at' => $this->paid_at?->format('Y-m-d H:i:s'),
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'shu_period' => $this->when(
                $this->relationLoaded('shuPeriod') && $this->shuPeriod,
                [
                    'id' => $this->shuPeriod->id,
                    'period_year' => $this->shuPeriod->period_year,
                    'period_start_date' => $this->shuPeriod->period_start_date?->format('Y-m-d'),
                    'period_end_date' => $this->shuPeriod->period_end_date?->format('Y-m-d'),
                    'period_label' => $this->shuPeriod->period_label ?? "SHU Tahun {$this->shuPeriod->period_year}",
                    'shu_amount' => (int) round($this->shuPeriod->shu_amount ?? 0),
                    'status' => $this->shuPeriod->status,
                ]
            ),
        ];
    }

    /**
     * Get status label in Indonesian
     */
    private function getStatusLabel(): string
    {
        return match ($this->status) {
            'pending' => 'Menunggu Persetujuan',
            'approved' => 'Disetujui',
            'paid' => 'Sudah Dibayar',
            'cancelled' => 'Dibatalkan',
            default => $this->status,
        };
    }
}
