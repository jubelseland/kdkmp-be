<?php

use App\Models\Activity;
use App\Support\DailyCountSeries;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->today = CarbonImmutable::parse('2026-11-28');

    $rows = [
        '2026-11-21 23:59:59' => 'series',  // di luar jendela 7 hari
        '2026-11-22 00:00:00' => 'series',  // hari pertama jendela
        '2026-11-22 08:00:00' => 'series',
        '2026-11-25 12:00:00' => 'series',
        '2026-11-25 13:00:00' => 'other',   // disaring oleh query dasar
        '2026-11-28 23:59:59' => 'series',  // hari ini
        '2026-11-29 00:00:00' => 'series',  // besok, di luar jendela
    ];

    foreach ($rows as $timestamp => $logName) {
        DB::table('activity_log')->insert([
            'log_name' => $logName,
            'description' => $timestamp,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }
});

test('daily series matches the old one-query-per-day loop', function () {
    $expected = [];

    for ($i = 6; $i >= 0; $i--) {
        $expected[] = Activity::query()
            ->where('log_name', 'series')
            ->whereDate('created_at', $this->today->subDays($i)->toDateString())
            ->count();
    }

    $actual = DailyCountSeries::lastDays(Activity::query()->where('log_name', 'series'), 'created_at', today: $this->today);

    expect($actual)->toBe($expected)
        ->and($actual)->toBe([2, 0, 0, 1, 0, 0, 1]);
});

test('daily series runs a single query', function () {
    DB::enableQueryLog();

    DailyCountSeries::lastDays(Activity::query()->where('log_name', 'series'), 'created_at', today: $this->today);

    expect(DB::getQueryLog())->toHaveCount(1);
});

test('daily series supports a custom number of days', function () {
    expect(DailyCountSeries::lastDays(Activity::query()->where('log_name', 'series'), 'created_at', 3, $this->today))
        ->toBe([0, 0, 1]);
});
