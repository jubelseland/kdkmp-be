<?php

namespace App\Services\Pimpinan;

use App\Enums\Quarter;
use App\Enums\ReportingPeriodStatus;
use App\Models\ReportingPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Membuat periode triwulan otomatis dan mengunci periode yang masa tenggangnya lewat.
 * Periode tidak diinput dinas: tahun + triwulan sudah menentukan tanggalnya.
 */
class ReportingPeriodService
{
    public function __construct(
        private readonly PeriodSnapshotService $snapshots,
    ) {}

    /**
     * Buat periode yang belum ada dari tahun awal konfigurasi sampai triwulan setelah yang berjalan.
     *
     * @return Collection<int, ReportingPeriod> periode yang baru dibuat
     */
    public function generate(?Carbon $today = null): Collection
    {
        $today ??= now();
        $created = collect();

        $year = (int) config('pimpinan.first_period_year');
        $quarter = Quarter::Q1;

        $currentQuarter = (int) ceil($today->month / 3);
        [$lastYear, $lastQuarter] = $currentQuarter === 4
            ? [$today->year + 1, 1]
            : [$today->year, $currentQuarter + 1];

        while ($year < $lastYear || ($year === $lastYear && $quarter->value <= $lastQuarter)) {
            $start = Carbon::create($year, ($quarter->value - 1) * 3 + 1, 1)->startOfDay();

            $period = ReportingPeriod::query()->firstOrCreate(
                ['year' => $year, 'quarter' => $quarter->value],
                [
                    'start_date' => $start->toDateString(),
                    'end_date' => $start->copy()->addMonths(3)->subDay()->toDateString(),
                    'status' => ReportingPeriodStatus::Open->value,
                ],
            );

            if ($period->wasRecentlyCreated) {
                $created->push($period);
            }

            if ($quarter === Quarter::Q4) {
                $year++;
                $quarter = Quarter::Q1;
            } else {
                $quarter = Quarter::from($quarter->value + 1);
            }
        }

        return $created;
    }

    /**
     * Snapshot lalu kunci periode terbuka yang masa tenggangnya sudah lewat.
     * Snapshot gagal = periode tidak dikunci.
     *
     * @return Collection<int, ReportingPeriod> periode yang dikunci
     */
    public function lockDue(?Carbon $today = null): Collection
    {
        $today ??= now();
        $cutoff = $today->copy()->startOfDay()->subDays((int) config('pimpinan.period_lock_grace_days'));

        return ReportingPeriod::query()
            ->open()
            ->whereDate('end_date', '<=', $cutoff)
            ->orderBy('year')
            ->orderBy('quarter')
            ->get()
            ->each(function (ReportingPeriod $period): void {
                $this->snapshots->capture($period);
                $period->update(['status' => ReportingPeriodStatus::Locked->value]);
            });
    }
}
