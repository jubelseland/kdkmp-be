<?php

namespace App\Support\Health;

use App\Models\Activity;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

/**
 * Memantau laju pertumbuhan activity_log (baris per 24 jam) agar lonjakan
 * dari model berisik terdeteksi dalam hitungan hari, bukan setelah tabel membengkak.
 */
class ActivityLogGrowthCheck extends Check
{
    protected int $warnWhenRowsPerDayAbove = 20000;

    protected int $failWhenRowsPerDayAbove = 50000;

    public function warnWhenRowsPerDayAbove(int $rows): static
    {
        $this->warnWhenRowsPerDayAbove = $rows;

        return $this;
    }

    public function failWhenRowsPerDayAbove(int $rows): static
    {
        $this->failWhenRowsPerDayAbove = $rows;

        return $this;
    }

    public function run(): Result
    {
        $rowsLast24Hours = Activity::query()
            ->where('created_at', '>=', now()->subDay())
            ->count();

        $topSources = Activity::query()
            ->where('created_at', '>=', now()->subDay())
            ->selectRaw('log_name, subject_type, COUNT(*) as total')
            ->groupBy('log_name', 'subject_type')
            ->orderByDesc('total')
            ->limit(3)
            ->get()
            ->map(fn (Activity $row): string => "{$row->log_name}/".($row->subject_type ?? '-')." ({$row->total})")
            ->implode(', ');

        $result = Result::make()
            ->meta(['rows_last_24_hours' => $rowsLast24Hours, 'top_sources' => $topSources])
            ->shortSummary("{$rowsLast24Hours} baris/24 jam");

        $message = "activity_log bertambah {$rowsLast24Hours} baris dalam 24 jam. Sumber terbesar: {$topSources}";

        if ($rowsLast24Hours > $this->failWhenRowsPerDayAbove) {
            return $result->failed($message);
        }

        if ($rowsLast24Hours > $this->warnWhenRowsPerDayAbove) {
            return $result->warning($message);
        }

        return $result->ok();
    }
}
