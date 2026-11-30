<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;

/**
 * Pengganti whereDate/whereMonth/whereYear yang ramah index.
 *
 * whereDate('kolom', ...) menghasilkan DATE(kolom) sehingga MySQL tidak bisa memakai index
 * dan memindai seluruh tabel. Macro di sini membandingkan kolom mentah dengan rentang
 * [awal hari, awal hari berikutnya), hasilnya identik untuk kolom DATE maupun DATETIME,
 * tetapi index pada kolom tersebut tetap terpakai.
 *
 * Tersedia di Query Builder dan Eloquent Builder:
 * - whereDateFrom($kolom, $tanggal)    ≡ whereDate($kolom, '>=', $tanggal)
 * - whereDateUntil($kolom, $tanggal)   ≡ whereDate($kolom, '<=', $tanggal)
 * - whereDateBefore($kolom, $tanggal)  ≡ whereDate($kolom, '<', $tanggal)
 * - whereDateAfter($kolom, $tanggal)   ≡ whereDate($kolom, '>', $tanggal)
 * - whereOnDate($kolom, $tanggal)      ≡ whereDate($kolom, $tanggal)
 * - whereInMonthOf($kolom, $tanggal)   ≡ whereMonth + whereYear dari $tanggal
 *
 * Nilai null diteruskan ke whereDate asli agar perilakunya sama persis dengan sebelumnya.
 */
class DateRangeQueryMacros
{
    public static function register(): void
    {
        Builder::macro('whereDateFrom', function (string $column, DateTimeInterface|string|null $date): Builder {
            /** @var Builder $this */
            return $date === null
                ? $this->whereDate($column, '>=', $date)
                : $this->where($column, '>=', DateRangeQueryMacros::startOfDay($date));
        });

        Builder::macro('whereDateUntil', function (string $column, DateTimeInterface|string|null $date): Builder {
            /** @var Builder $this */
            return $date === null
                ? $this->whereDate($column, '<=', $date)
                : $this->where($column, '<', DateRangeQueryMacros::startOfNextDay($date));
        });

        Builder::macro('whereDateBefore', function (string $column, DateTimeInterface|string|null $date): Builder {
            /** @var Builder $this */
            return $date === null
                ? $this->whereDate($column, '<', $date)
                : $this->where($column, '<', DateRangeQueryMacros::startOfDay($date));
        });

        Builder::macro('whereDateAfter', function (string $column, DateTimeInterface|string|null $date): Builder {
            /** @var Builder $this */
            return $date === null
                ? $this->whereDate($column, '>', $date)
                : $this->where($column, '>=', DateRangeQueryMacros::startOfNextDay($date));
        });

        Builder::macro('whereOnDate', function (string $column, DateTimeInterface|string|null $date): Builder {
            /** @var Builder $this */
            if ($date === null) {
                return $this->whereDate($column, '=', $date);
            }

            return $this->where($column, '>=', DateRangeQueryMacros::startOfDay($date))
                ->where($column, '<', DateRangeQueryMacros::startOfNextDay($date));
        });

        Builder::macro('whereInMonthOf', function (string $column, DateTimeInterface|string $date): Builder {
            /** @var Builder $this */
            $month = DateRangeQueryMacros::parse($date)->startOfMonth();

            return $this->where($column, '>=', $month->toDateTimeString())
                ->where($column, '<', $month->addMonth()->toDateTimeString());
        });
    }

    public static function startOfDay(DateTimeInterface|string $date): string
    {
        return static::parse($date)->startOfDay()->toDateTimeString();
    }

    public static function startOfNextDay(DateTimeInterface|string $date): string
    {
        return static::parse($date)->startOfDay()->addDay()->toDateTimeString();
    }

    public static function parse(DateTimeInterface|string $date): CarbonImmutable
    {
        return $date instanceof DateTimeInterface
            ? CarbonImmutable::instance($date)
            : CarbonImmutable::parse($date);
    }
}
