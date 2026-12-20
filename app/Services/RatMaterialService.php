<?php

namespace App\Services;

use App\Enums\RatMeetingStatus;
use App\Models\RatMeeting;
use App\Models\RatMeetingMaterial;
use App\Models\ShuPeriod;
use App\Models\ShuPeriodAllocation;
use Illuminate\Support\Facades\DB;

/**
 * Mengumumkan rapat anggota dan membekukan bahannya (laporan keuangan dan perhitungan SHU),
 * agar angka yang dibaca anggota sama dengan yang nanti disahkan.
 */
class RatMaterialService
{
    public function __construct(
        protected RatReadinessService $readiness,
        protected FinancialReportService $reports,
    ) {}

    /**
     * @throws \Exception
     */
    public function announce(RatMeeting $meeting, ?int $announcedBy = null): RatMeeting
    {
        if (! $meeting->isDraft()) {
            throw new \Exception('Hanya rapat berstatus draf yang dapat diumumkan.');
        }

        $unmet = $this->readiness->unmetRequirements($meeting);

        if ($unmet !== []) {
            throw new \Exception('Rapat belum dapat diumumkan. Syarat yang belum terpenuhi: '.implode('; ', $unmet).'.');
        }

        if ($meeting->isAnnual() && $this->hasOtherActiveAnnualMeeting($meeting)) {
            throw new \Exception("Sudah ada RAT tahun buku {$meeting->fiscal_year} yang diumumkan atau disahkan.");
        }

        return DB::transaction(function () use ($meeting, $announcedBy): RatMeeting {
            $meeting->materials()->delete();

            $shuPeriod = $meeting->isAnnual() ? $this->readiness->resolveShuPeriod($meeting) : null;

            if ($meeting->isAnnual()) {
                foreach ($this->buildMaterials($meeting, $shuPeriod) as $type => [$title, $payload]) {
                    $meeting->materials()->create([
                        'material_type' => $type,
                        'title' => $title,
                        'payload' => $payload,
                        'captured_at' => now(),
                    ]);
                }
            }

            $meeting->update([
                'shu_period_id' => $shuPeriod?->id ?? $meeting->shu_period_id,
                'status' => RatMeetingStatus::Announced,
                'announced_at' => now(),
                'announced_by' => $announcedBy,
            ]);

            app(RatAttendanceService::class)->inviteEligibleMembers($meeting);

            return $meeting->refresh();
        });
    }

    /**
     * @throws \Exception
     */
    public function cancel(RatMeeting $meeting, string $reason): RatMeeting
    {
        if (! in_array($meeting->status, [RatMeetingStatus::Draft, RatMeetingStatus::Announced], true)) {
            throw new \Exception("Rapat berstatus {$meeting->status->getLabel()} tidak dapat dibatalkan.");
        }

        $meeting->update([
            'status' => RatMeetingStatus::Cancelled,
            'cancelled_at' => now(),
            'cancellation_reason' => $reason,
        ]);

        return $meeting->refresh();
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    protected function buildMaterials(RatMeeting $meeting, ShuPeriod $shuPeriod): array
    {
        $cooperativeId = (int) $meeting->cooperative_id;
        $start = $meeting->fiscalYearStart();
        $end = $meeting->fiscalYearEnd();
        $year = $meeting->fiscal_year;

        return [
            RatMeetingMaterial::BALANCE_SHEET => ["Laporan Posisi Keuangan per 31 Desember {$year}", $this->normalize($this->reports->getBalanceSheet($cooperativeId, $end))],
            RatMeetingMaterial::INCOME_STATEMENT => ["Laporan Perhitungan Hasil Usaha {$year}", $this->normalize($this->reports->getIncomeStatement($cooperativeId, $start, $end))],
            RatMeetingMaterial::EQUITY_STATEMENT => ["Laporan Perubahan Ekuitas {$year}", $this->normalize($this->reports->getEquityStatement($cooperativeId, $start, $end))],
            RatMeetingMaterial::CASH_FLOW => ["Laporan Arus Kas {$year}", $this->normalize($this->reports->getCashFlowStatement($cooperativeId, $start, $end))],
            RatMeetingMaterial::SHU_CALCULATION => ["Perhitungan dan Rencana Pembagian SHU {$year}", $this->shuPayload($shuPeriod)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function shuPayload(ShuPeriod $period): array
    {
        return [
            'shu_period_id' => $period->id,
            'period_year' => (int) $period->period_year,
            'total_revenue' => (float) $period->total_revenue,
            'total_cogs' => (float) $period->total_cogs,
            'total_expense' => (float) $period->total_expense,
            'shu_before_tax' => (float) $period->shu_before_tax,
            'tax_amount' => (float) $period->tax_amount,
            'prior_loss_offset' => (float) $period->prior_loss_offset,
            'shu_amount' => (float) $period->shu_amount,
            'allocations' => $period->allocations()
                ->with('chartOfAccount:id,code,name')
                ->orderBy('order')
                ->get()
                ->map(fn (ShuPeriodAllocation $allocation): array => [
                    'name' => $allocation->allocation_name,
                    'code' => $allocation->allocation_code,
                    'percentage' => (float) $allocation->percentage,
                    'amount' => (float) $allocation->amount,
                    'account_code' => $allocation->chartOfAccount?->code,
                    'account_name' => $allocation->chartOfAccount?->name,
                ])
                ->all(),
        ];
    }

    protected function hasOtherActiveAnnualMeeting(RatMeeting $meeting): bool
    {
        return RatMeeting::query()
            ->where('cooperative_id', $meeting->cooperative_id)
            ->where('fiscal_year', $meeting->fiscal_year)
            ->where('meeting_type', $meeting->meeting_type)
            ->whereKeyNot($meeting->getKey())
            ->whereIn('status', [RatMeetingStatus::Announced, RatMeetingStatus::InProgress, RatMeetingStatus::Ratified])
            ->exists();
    }

    /**
     * Ubah hasil laporan (bisa berisi Collection atau objek) menjadi array polos agar aman disimpan sebagai JSON.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    protected function normalize(array $report): array
    {
        return json_decode(json_encode($report, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }
}
