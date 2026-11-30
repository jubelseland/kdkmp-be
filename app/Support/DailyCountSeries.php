<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Deret jumlah baris per hari untuk grafik kecil (sparkline) widget.
 *
 * Menggantikan pola "satu query COUNT per hari" (7 query untuk 7 hari) dengan satu query
 * GROUP BY. Filter tanggal memakai rentang mentah sehingga index pada kolom tetap terpakai;
 * global scope (mis. tenant koperasi) pada query Eloquent tetap berlaku.
 */
class DailyCountSeries
{
    /**
     * Jumlah baris untuk $days hari terakhir (termasuk hari ini), urut dari yang terlama.
     *
     * @return list<int>
     */
    public static function lastDays(Builder $query, string $column, int $days = 7, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $firstDay = $today->subDays($days - 1);

        $wrappedColumn = $query->getQuery()->getGrammar()->wrap($column);

        $countsPerDay = (clone $query)
            ->reorder()
            ->selectRaw("DATE({$wrappedColumn}) as series_day, COUNT(*) as series_count")
            ->whereDateFrom($column, $firstDay)
            ->whereDateUntil($column, $today)
            ->groupBy('series_day')
            ->pluck('series_count', 'series_day');

        $series = [];

        for ($day = $firstDay; $day->lte($today); $day = $day->addDay()) {
            $series[] = (int) ($countsPerDay[$day->toDateString()] ?? 0);
        }

        return $series;
    }
}
