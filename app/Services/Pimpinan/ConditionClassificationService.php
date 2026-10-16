<?php

namespace App\Services\Pimpinan;

use App\Enums\ConditionClassification;
use App\Enums\FollowUpStatus;
use App\Enums\HealthCategory;
use App\Enums\MonitoringStatus;
use App\Enums\SystemUsageLevel;
use App\Models\Cooperative;
use App\Models\CooperativeDocument;
use App\Models\CooperativeDocumentType;
use App\Models\CooperativeMonitoringFinding;
use App\Models\CooperativePerformanceAssessment;
use App\Models\CooperativePeriodSnapshot;
use App\Models\ReportingPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mesin klasifikasi 4 warna KDKMP (fase 5).
 *
 * Dimensi: pemakaian sistem + kinerja MVP 6 (jika ada) + tindak lanjut + kelengkapan dokumen.
 * Label gabungan = worst-wins. Asumsi kerja — belum dikunci dinas.
 */
class ConditionClassificationService
{
    public function __construct(
        private readonly SystemUsageService $systemUsage,
    ) {}

    /**
     * @return array{
     *     classification: ConditionClassification,
     *     dimensions: array{
     *         usage: ConditionClassification,
     *         performance: ?ConditionClassification,
     *         follow_up: ConditionClassification,
     *         documents: ?ConditionClassification
     *     },
     *     reasons: list<string>
     * }
     */
    public function classify(
        Cooperative $cooperative,
        SystemUsageLevel $usage,
        ?CooperativePerformanceAssessment $assessment,
        bool $hasOverdueFinding,
        bool $hasOpenFinding,
        ?bool $documentsComplete,
    ): array {
        $usageLevel = $this->fromUsage($usage);
        $performanceLevel = $assessment !== null ? $this->fromPerformance($assessment) : null;
        $followUpLevel = $this->fromFollowUp($hasOverdueFinding, $hasOpenFinding);
        $documentsLevel = $documentsComplete === null
            ? null
            : ($documentsComplete ? ConditionClassification::Baik : ConditionClassification::Cukup);

        $parts = array_values(array_filter([
            $usageLevel,
            $performanceLevel,
            $followUpLevel,
            $documentsLevel,
        ]));

        $classification = ConditionClassification::worst($parts);

        return [
            'classification' => $classification,
            'dimensions' => [
                'usage' => $usageLevel,
                'performance' => $performanceLevel,
                'follow_up' => $followUpLevel,
                'documents' => $documentsLevel,
            ],
            'reasons' => $this->reasons(
                $usage,
                $usageLevel,
                $performanceLevel,
                $followUpLevel,
                $hasOverdueFinding,
                $hasOpenFinding,
                $documentsLevel,
                $documentsComplete,
            ),
        ];
    }

    /**
     * Hitung sebaran 4 warna untuk scope dashboard.
     *
     * @return array{
     *     counts: array<string, int>,
     *     open_follow_ups: int,
     * }
     */
    public function summary(?int $districtId = null, ?ReportingPeriod $period = null): array
    {
        $map = $this->classifyScope($districtId, $period);

        $counts = array_fill_keys(
            array_map(fn (ConditionClassification $c): string => $c->value, ConditionClassification::cases()),
            0,
        );

        foreach ($map as $row) {
            $counts[$row['classification']->value]++;
        }

        return [
            'counts' => $counts,
            'open_follow_ups' => $this->openFollowUpCount($districtId, $period),
        ];
    }

    /**
     * ID koperasi per klasifikasi (untuk filter tabel / drill-down).
     *
     * @return list<int>
     */
    public function cooperativeIdsFor(
        ConditionClassification $classification,
        ?int $districtId = null,
        ?ReportingPeriod $period = null,
    ): array {
        return collect($this->classifyScope($districtId, $period))
            ->filter(fn (array $row): bool => $row['classification'] === $classification)
            ->keys()
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @param  Builder<Cooperative>  $query
     * @return Builder<Cooperative>
     */
    public function constrainToClassification(
        Builder $query,
        ConditionClassification $classification,
        ?ReportingPeriod $period = null,
    ): Builder {
        $ids = $this->cooperativeIdsFor($classification, null, $period);

        if ($ids === []) {
            return $query->whereRaw('0 = 1');
        }

        return $query->whereIn('cooperatives.id', $ids);
    }

    /**
     * @return array<int, array{classification: ConditionClassification, reasons: list<string>}>
     */
    public function classifyScope(?int $districtId = null, ?ReportingPeriod $period = null): array
    {
        if (
            $period !== null
            && $period->isLocked()
            && CooperativePeriodSnapshot::query()
                ->where('reporting_period_id', $period->id)
                ->whereNotNull('condition_classification')
                ->exists()
        ) {
            return $this->classifyScopeFromSnapshots($districtId, $period);
        }

        return $this->classifyScopeLive($districtId, $period);
    }

    /**
     * Selalu hitung live (dipakai saat capture snapshot agar tidak baca snapshot lama).
     *
     * @return array<int, array{classification: ConditionClassification, reasons: list<string>}>
     */
    public function classifyScopeLive(?int $districtId = null, ?ReportingPeriod $period = null): array
    {
        $cooperatives = $this->systemUsage
            ->scopeQuery($this->baseQuery($districtId))
            ->get();

        if ($cooperatives->isEmpty()) {
            return [];
        }

        $ids = $cooperatives->pluck('id');
        $assessments = $this->assessmentsByCooperative($ids, $period);
        [$overdueIds, $openIds] = $this->findingFlags($ids, $period);
        $documentComplete = $this->documentsCompleteByCooperative($ids);

        $result = [];

        foreach ($cooperatives as $cooperative) {
            $usage = $this->systemUsage->levelFromRecord($cooperative);
            $classified = $this->classify(
                $cooperative,
                $usage,
                $assessments->get($cooperative->id),
                isset($overdueIds[$cooperative->id]),
                isset($openIds[$cooperative->id]),
                $documentComplete[$cooperative->id] ?? null,
            );

            $result[$cooperative->id] = [
                'classification' => $classified['classification'],
                'reasons' => $classified['reasons'],
            ];
        }

        return $result;
    }

    /**
     * @return array<int, array{classification: ConditionClassification, reasons: list<string>}>
     */
    private function classifyScopeFromSnapshots(?int $districtId, ReportingPeriod $period): array
    {
        $rows = CooperativePeriodSnapshot::query()
            ->where('reporting_period_id', $period->id)
            ->whereNotNull('condition_classification')
            ->when(
                $districtId !== null,
                fn (Builder $builder) => $builder->whereHas(
                    'cooperative.village',
                    fn (Builder $villageQuery) => $villageQuery->where('district_id', $districtId),
                ),
            )
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $result[$row->cooperative_id] = [
                'classification' => $row->condition_classification,
                'reasons' => $row->condition_dimensions['reasons'] ?? ['Dari snapshot triwulan terkunci'],
            ];
        }

        return $result;
    }

    public function fromUsage(SystemUsageLevel $usage): ConditionClassification
    {
        return match ($usage) {
            SystemUsageLevel::BelumAkun => ConditionClassification::Prioritas,
            SystemUsageLevel::AkunBelumPakai => ConditionClassification::PerluPembinaan,
            SystemUsageLevel::PakaiSebagian => ConditionClassification::Cukup,
            SystemUsageLevel::PakaiAktif => ConditionClassification::Baik,
        };
    }

    public function fromPerformance(CooperativePerformanceAssessment $assessment): ConditionClassification
    {
        $worstCategory = $assessment->relationLoaded('scores')
            ? $assessment->scores
                ->map(fn ($score) => $score->category)
                ->filter()
                ->sortByDesc(fn (HealthCategory $category): int => match ($category) {
                    HealthCategory::TidakSehat => 4,
                    HealthCategory::KurangSehat => 3,
                    HealthCategory::CukupSehat => 2,
                    HealthCategory::Sehat => 1,
                })
                ->first()
            : null;

        $fromCategory = match ($worstCategory) {
            HealthCategory::TidakSehat => ConditionClassification::Prioritas,
            HealthCategory::KurangSehat => ConditionClassification::PerluPembinaan,
            HealthCategory::CukupSehat => ConditionClassification::Cukup,
            HealthCategory::Sehat => ConditionClassification::Baik,
            default => null,
        };

        $score = $assessment->mvp_score_percent !== null
            ? (float) $assessment->mvp_score_percent
            : null;

        $fromScore = match (true) {
            $score === null => null,
            $score < 51.0 => ConditionClassification::Prioritas,
            $score < 66.0 => ConditionClassification::PerluPembinaan,
            $score < 80.0 => ConditionClassification::Cukup,
            default => ConditionClassification::Baik,
        };

        return ConditionClassification::worst(array_values(array_filter([$fromCategory, $fromScore])));
    }

    public function fromFollowUp(bool $hasOverdue, bool $hasOpen): ConditionClassification
    {
        if ($hasOverdue) {
            return ConditionClassification::Prioritas;
        }

        if ($hasOpen) {
            return ConditionClassification::PerluPembinaan;
        }

        return ConditionClassification::Baik;
    }

    /**
     * @param  list<string>  ...
     * @return list<string>
     */
    private function reasons(
        SystemUsageLevel $usage,
        ConditionClassification $usageLevel,
        ?ConditionClassification $performanceLevel,
        ConditionClassification $followUpLevel,
        bool $hasOverdue,
        bool $hasOpen,
        ?ConditionClassification $documentsLevel,
        ?bool $documentsComplete,
    ): array {
        $reasons = [
            'Pemakaian sistem: '.$usage->label().' → '.$usageLevel->label(),
        ];

        if ($performanceLevel !== null) {
            $reasons[] = 'Kinerja MVP: '.$performanceLevel->label();
        } else {
            $reasons[] = 'Kinerja MVP: belum dinilai';
        }

        if ($hasOverdue) {
            $reasons[] = 'Tindak lanjut: ada rekomendasi terlambat → '.$followUpLevel->label();
        } elseif ($hasOpen) {
            $reasons[] = 'Tindak lanjut: ada rekomendasi open → '.$followUpLevel->label();
        } else {
            $reasons[] = 'Tindak lanjut: tidak ada tunggakan';
        }

        if ($documentsComplete === false) {
            $reasons[] = 'Dokumen wajib: belum lengkap → '.$documentsLevel?->label();
        } elseif ($documentsComplete === true) {
            $reasons[] = 'Dokumen wajib: lengkap';
        }

        return $reasons;
    }

    /**
     * @param  Collection<int, int>  $cooperativeIds
     * @return Collection<int, CooperativePerformanceAssessment>
     */
    private function assessmentsByCooperative(Collection $cooperativeIds, ?ReportingPeriod $period): Collection
    {
        if ($cooperativeIds->isEmpty()) {
            return collect();
        }

        $query = CooperativePerformanceAssessment::query()
            ->with('scores')
            ->whereIn('cooperative_id', $cooperativeIds)
            ->when(
                $period !== null,
                fn (Builder $builder) => $builder->where('reporting_period_id', $period->id),
                fn (Builder $builder) => $builder->orderByDesc('assessed_at')->orderByDesc('id'),
            );

        if ($period !== null) {
            return $query->get()->keyBy('cooperative_id');
        }

        return $query->get()->groupBy('cooperative_id')->map->first();
    }

    /**
     * @param  Collection<int, int>  $cooperativeIds
     * @return array{0: array<int, true>, 1: array<int, true>}
     */
    private function findingFlags(Collection $cooperativeIds, ?ReportingPeriod $period): array
    {
        if ($cooperativeIds->isEmpty()) {
            return [[], []];
        }

        $rows = CooperativeMonitoringFinding::query()
            ->select([
                'cooperative_monitoring_findings.id',
                'cooperative_monitorings.cooperative_id',
                'cooperative_monitoring_findings.status',
                'cooperative_monitorings.follow_up_due_at',
            ])
            ->join(
                'cooperative_monitorings',
                'cooperative_monitorings.id',
                '=',
                'cooperative_monitoring_findings.cooperative_monitoring_id',
            )
            ->where('cooperative_monitorings.status', MonitoringStatus::Sudah->value)
            ->whereIn('cooperative_monitorings.cooperative_id', $cooperativeIds)
            ->where('cooperative_monitoring_findings.status', FollowUpStatus::Open->value)
            ->when(
                $period !== null,
                fn (Builder $builder) => $builder->where('cooperative_monitorings.reporting_period_id', $period->id),
            )
            ->get();

        // Bukti koperasi terkirim sebelum batas waktu → tidak dihitung terlambat (masih "open" sampai diverifikasi).
        $pendingOnTimeIds = $rows->isEmpty()
            ? []
            : CooperativeMonitoringFinding::query()
                ->whereIn('cooperative_monitoring_findings.id', $rows->pluck('id'))
                ->pendingVerificationOnTime()
                ->pluck('cooperative_monitoring_findings.id')
                ->flip()
                ->all();

        $overdue = [];
        $open = [];

        foreach ($rows as $row) {
            $cooperativeId = (int) $row->cooperative_id;
            $open[$cooperativeId] = true;

            if (
                $row->follow_up_due_at !== null
                && Carbon::parse($row->follow_up_due_at)->lt(Carbon::today())
                && ! isset($pendingOnTimeIds[$row->id])
            ) {
                $overdue[$cooperativeId] = true;
            }
        }

        return [$overdue, $open];
    }

    /**
     * @param  Collection<int, int>  $cooperativeIds
     * @return array<int, bool|null>
     */
    private function documentsCompleteByCooperative(Collection $cooperativeIds): array
    {
        $requiredTypeIds = CooperativeDocumentType::query()
            ->where('is_required', true)
            ->pluck('id');

        if ($requiredTypeIds->isEmpty() || $cooperativeIds->isEmpty()) {
            return [];
        }

        $requiredCount = $requiredTypeIds->count();

        $uploaded = CooperativeDocument::query()
            ->select('cooperative_id', DB::raw('count(distinct cooperative_document_type_id) as uploaded_types'))
            ->whereIn('cooperative_id', $cooperativeIds)
            ->whereIn('cooperative_document_type_id', $requiredTypeIds)
            ->groupBy('cooperative_id')
            ->pluck('uploaded_types', 'cooperative_id');

        $result = [];

        foreach ($cooperativeIds as $id) {
            $result[(int) $id] = ((int) ($uploaded[$id] ?? 0)) >= $requiredCount;
        }

        return $result;
    }

    private function openFollowUpCount(?int $districtId, ?ReportingPeriod $period): int
    {
        return CooperativeMonitoringFinding::query()
            ->where('status', FollowUpStatus::Open->value)
            ->whereHas('monitoring', function (Builder $monitoringQuery) use ($districtId, $period): void {
                $monitoringQuery
                    ->where('status', MonitoringStatus::Sudah->value)
                    ->when(
                        $period !== null,
                        fn (Builder $builder) => $builder->where('reporting_period_id', $period->id),
                    )
                    ->whereHas('cooperative', function (Builder $cooperativeQuery) use ($districtId): void {
                        $cooperativeQuery->kdkmp()->when(
                            $districtId !== null,
                            fn (Builder $builder) => $builder->whereHas(
                                'village',
                                fn (Builder $villageQuery) => $villageQuery->where('district_id', $districtId),
                            ),
                        );
                    });
            })
            ->count();
    }

    private function baseQuery(?int $districtId): Builder
    {
        $query = Cooperative::query()->kdkmp();

        if ($districtId !== null) {
            $query->whereHas('village', fn (Builder $q) => $q->where('district_id', $districtId));
        }

        return $query;
    }
}
