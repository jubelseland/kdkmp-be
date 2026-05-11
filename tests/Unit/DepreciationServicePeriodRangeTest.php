<?php

use App\Services\DepreciationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('menolak format periode yang tidak valid', function (): void {
    expect(fn () => DepreciationService::processDepreciationForPeriodRange('invalid', '2024-02', null))
        ->toThrow(InvalidArgumentException::class);
});

it('menolak awal periode setelah akhir periode', function (): void {
    expect(fn () => DepreciationService::processDepreciationForPeriodRange('2025-01', '2024-02', null))
        ->toThrow(InvalidArgumentException::class);
});
