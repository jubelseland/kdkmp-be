<?php

namespace App\Services\Pimpinan;

use App\Enums\FollowUpDisplayStatus;
use App\Enums\FollowUpStatus;
use App\Enums\MonitoringAspect;
use App\Enums\MonitoringStatus;
use App\Models\CooperativeMonitoringFinding;
use App\Models\ReportingPeriod;
use App\Support\Pimpinan\PimpinanRequestMemo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Ringkasan pembinaan/tindak lanjut dari temuan BA LHP per rekomendasi.
 */
class PembinaanOverviewService
{
    /**
     * @return array{
     *     period: ?array{id: int, label: string},
     *     with_findings: int,
     *     findings_total: int,
     *     open: int,
     *     submitted: int,
     *     done: int,
     *     overdue: int,
     *     due_soon: int,
     *     with_evidence: int,
     *     by_aspect: array<string, array{label: string, count: int}>,
     * }
     */
    public function summary(?ReportingPeriod $period = null, ?int $districtId = null): array
    {
        $key = 'pembinaan-summary:'.($period?->id ?? 'all').':'.($districtId ?? 'all');

        return PimpinanRequestMemo::remember($key, function () use ($period, $districtId): array {
            $rows = $this->findingsQuery($period, $districtId)
                ->with(['monitoring:id,reporting_period_id,status,follow_up_due_at', 'latestSubmission'])
                ->get();

            $byAspect = collect(MonitoringAspect::cases())
                ->mapWithKeys(fn (MonitoringAspect $aspect): array => [
                    $aspect->value => ['label' => $aspect->label(), 'count' => 0],
                ])
                ->all();

            $open = 0;
            $submitted = 0;
            $done = 0;
            $overdue = 0;
            $dueSoon = 0;
            $withEvidence = 0;
            $today = Carbon::today();
            $soonLimit = $today->copy()->addDays(14);
            $monitoringIds = [];

            foreach ($rows as $finding) {
                $monitoring = $finding->monitoring;
                if ($monitoring === null) {
                    continue;
                }

                $monitoringIds[$monitoring->id] = true;
                $aspect = $finding->aspect?->value;
                if ($aspect !== null && isset($byAspect[$aspect])) {
                    $byAspect[$aspect]['count']++;
                }

                if ($finding->hasEvidence()) {
                    $withEvidence++;
                }

                $display = $finding->displayStatus($monitoring->follow_up_due_at);

                match ($display) {
                    FollowUpDisplayStatus::Submitted => $submitted++,
                    FollowUpDisplayStatus::Done => $done++,
                    FollowUpDisplayStatus::Overdue => $overdue++,
                    FollowUpDisplayStatus::Open => $open++,
                };

                if (
                    $display === FollowUpDisplayStatus::Open
                    && $monitoring->follow_up_due_at !== null
                    && $monitoring->follow_up_due_at->gte($today)
                    && $monitoring->follow_up_due_at->lte($soonLimit)
                ) {
                    $dueSoon++;
                }
            }

            return [
                'period' => $period === null ? null : [
                    'id' => $period->id,
                    'label' => $period->label(),
                ],
                'with_findings' => count($monitoringIds),
                'findings_total' => $rows->count(),
                'open' => $open,
                'submitted' => $submitted,
                'done' => $done,
                'overdue' => $overdue,
                'due_soon' => $dueSoon,
                'with_evidence' => $withEvidence,
                'by_aspect' => $byAspect,
            ];
        });
    }

    /**
     * Query dasar daftar rekomendasi (hanya monitoring status "sudah").
     *
     * @return Builder<CooperativeMonitoringFinding>
     */
    public function findingsQuery(?ReportingPeriod $period = null, ?int $districtId = null): Builder
    {
        return CooperativeMonitoringFinding::query()
            ->whereHas(
                'monitoring',
                function (Builder $monitoringQuery) use ($period, $districtId): void {
                    $monitoringQuery
                        ->where('status', MonitoringStatus::Sudah->value)
                        ->when(
                            $period !== null,
                            fn (Builder $builder) => $builder->where('reporting_period_id', $period->id),
                        )
                        ->when(
                            $districtId !== null,
                            fn (Builder $builder) => $builder->whereHas(
                                'cooperative.village',
                                fn (Builder $villageQuery) => $villageQuery->where('district_id', $districtId),
                            ),
                        );
                },
            );
    }

    /**
     * Filter status tampilan (open/submitted/done/overdue) atau jatuh tempo ≤ 14 hari (due_soon).
     * Bukti koperasi yang terkirim sebelum batas waktu = "Menunggu verifikasi", tidak dihitung terlambat.
     *
     * @param  Builder<CooperativeMonitoringFinding>  $query
     * @return Builder<CooperativeMonitoringFinding>
     */
    public function applyDisplayStatusFilter(Builder $query, string $status): Builder
    {
        $today = Carbon::today()->toDateString();
        $soonLimit = Carbon::today()->addDays(14)->toDateString();

        return match ($status) {
            FollowUpDisplayStatus::Done->value => $query->where('status', FollowUpStatus::Done->value),
            FollowUpDisplayStatus::Submitted->value => $query->pendingVerificationOnTime(),
            FollowUpDisplayStatus::Overdue->value => $query
                ->where('status', FollowUpStatus::Open->value)
                ->withoutPendingVerificationOnTime()
                ->whereHas(
                    'monitoring',
                    fn (Builder $monitoringQuery): Builder => $monitoringQuery
                        ->whereNotNull('follow_up_due_at')
                        ->whereDate('follow_up_due_at', '<', $today),
                ),
            FollowUpDisplayStatus::Open->value => $query
                ->where('status', FollowUpStatus::Open->value)
                ->withoutPendingVerificationOnTime()
                ->where(function (Builder $builder) use ($today): void {
                    $builder
                        ->whereHas(
                            'monitoring',
                            fn (Builder $monitoringQuery): Builder => $monitoringQuery
                                ->whereNull('follow_up_due_at'),
                        )
                        ->orWhereHas(
                            'monitoring',
                            fn (Builder $monitoringQuery): Builder => $monitoringQuery
                                ->whereDate('follow_up_due_at', '>=', $today),
                        );
                }),
            'due_soon' => $query
                ->where('status', FollowUpStatus::Open->value)
                ->withoutPendingVerificationOnTime()
                ->whereHas(
                    'monitoring',
                    fn (Builder $monitoringQuery): Builder => $monitoringQuery
                        ->whereNotNull('follow_up_due_at')
                        ->whereDate('follow_up_due_at', '>=', $today)
                        ->whereDate('follow_up_due_at', '<=', $soonLimit),
                ),
            default => $query,
        };
    }

    /**
     * @return array<string, string>
     */
    public function displayStatusFilterOptions(): array
    {
        return [
            FollowUpDisplayStatus::Open->value => FollowUpDisplayStatus::Open->label(),
            FollowUpDisplayStatus::Submitted->value => FollowUpDisplayStatus::Submitted->label(),
            FollowUpDisplayStatus::Done->value => FollowUpDisplayStatus::Done->label(),
            FollowUpDisplayStatus::Overdue->value => FollowUpDisplayStatus::Overdue->label(),
            'due_soon' => 'Jatuh tempo ≤ 14 hari',
        ];
    }
}
