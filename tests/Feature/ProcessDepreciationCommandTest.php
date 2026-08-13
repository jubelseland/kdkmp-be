<?php

use Illuminate\Support\Facades\Artisan;

it('gagal jika hanya --month tanpa --year', function (): void {
    $code = Artisan::call('depreciation:process', [
        '--month' => '2',
    ]);

    expect($code)->not->toBe(0);
});

it('gagal jika hanya --period-start tanpa --period-end', function (): void {
    $code = Artisan::call('depreciation:process', [
        '--period-start' => '2026-02',
    ]);

    expect($code)->not->toBe(0);
});

it('gagal jika format periode bukan YYYY-MM', function (): void {
    $code = Artisan::call('depreciation:process', [
        '--period-start' => 'invalid',
        '--period-end' => '2026-05',
    ]);

    expect($code)->not->toBe(0);
});
