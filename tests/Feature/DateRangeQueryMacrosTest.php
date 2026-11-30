<?php

use App\Models\ReportingPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Baris di sekitar batas hari, untuk kolom DATETIME (activity_log.created_at)
 * dan kolom DATE (reporting_periods.start_date).
 */
beforeEach(function () {
    $timestamps = [
        '2026-10-31 23:59:59',
        '2026-11-01 00:00:00',
        '2026-11-27 23:59:59',
        '2026-11-28 00:00:00',
        '2026-11-28 12:30:00',
        '2026-11-28 23:59:59',
        '2026-11-29 00:00:00',
        '2026-12-01 00:00:00',
    ];

    foreach ($timestamps as $timestamp) {
        DB::table('activity_log')->insert([
            'log_name' => 'date-macro-test',
            'description' => $timestamp,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    foreach (['2026-10-31', '2026-11-01', '2026-11-27', '2026-11-28', '2026-11-29', '2026-12-01'] as $index => $date) {
        DB::table('reporting_periods')->insert([
            'year' => 2090 + $index,
            'quarter' => 1,
            'start_date' => $date,
            'end_date' => $date,
            'status' => 'open',
        ]);
    }
});

/**
 * @return array{0: Builder, 1: string}
 */
function dateMacroTarget(string $type): array
{
    return $type === 'datetime'
        ? [DB::table('activity_log')->where('log_name', 'date-macro-test'), 'created_at']
        : [DB::table('reporting_periods')->where('year', '>=', 2090), 'start_date'];
}

/**
 * @return list<int>
 */
function matchingIds(Builder $query): array
{
    return $query->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
}

test('date range macros return the same rows as whereDate', function (string $type, string $macro, string $operator, mixed $date) {
    [$query, $column] = dateMacroTarget($type);

    $expected = matchingIds((clone $query)->whereDate($column, $operator, $date));
    $actual = matchingIds((clone $query)->{$macro}($column, $date));

    expect($actual)->toBe($expected)->not->toBeEmpty();
})->with(['datetime', 'date'])->with([
    'from string' => ['whereDateFrom', '>=', '2026-11-28'],
    'until string' => ['whereDateUntil', '<=', '2026-11-28'],
    'before string' => ['whereDateBefore', '<', '2026-11-28'],
    'after string' => ['whereDateAfter', '>', '2026-11-28'],
    'on string' => ['whereOnDate', '=', '2026-11-28'],
    'from carbon midday' => ['whereDateFrom', '>=', CarbonImmutable::parse('2026-11-28 15:45:00')],
    'until carbon end of day' => ['whereDateUntil', '<=', CarbonImmutable::parse('2026-11-28')->endOfDay()],
]);

test('whereInMonthOf matches whereMonth plus whereYear', function (string $type) {
    [$query, $column] = dateMacroTarget($type);
    $date = CarbonImmutable::parse('2026-11-15');

    $expected = matchingIds((clone $query)->whereMonth($column, $date->month)->whereYear($column, $date->year));

    expect(matchingIds((clone $query)->whereInMonthOf($column, $date)))->toBe($expected)->not->toBeEmpty();
})->with(['datetime', 'date']);

test('date range macros compare the raw column so indexes stay usable', function () {
    $sql = DB::table('activity_log')
        ->whereOnDate('created_at', '2026-11-28')
        ->whereDateFrom('updated_at', '2026-11-01')
        ->whereInMonthOf('created_at', '2026-11-28')
        ->toSql();

    expect(strtolower($sql))->not->toContain('date(')
        ->not->toContain('month(')
        ->not->toContain('year(');
});

test('date range macros are available on eloquent builders', function () {
    expect(ReportingPeriod::query()->whereOnDate('start_date', '2026-11-28')->count())->toBe(1);
});
