<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\ShuPeriod;
use App\Services\ShuCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Uji Periode Lama', 'slug' => 'koperasi-uji-periode-lama', 'village_id' => null,
        'status' => 'active', 'type' => CooperativeType::Umum,
    ]);

    $this->earlier = fn (string $status, float $shu): ShuPeriod => ShuPeriod::create([
        'cooperative_id' => $this->cooperative->id, 'period_year' => 2025,
        'period_start_date' => '2025-01-01', 'period_end_date' => '2025-12-31',
        'shu_amount' => $shu, 'status' => $status,
    ]);

    $this->calculate = fn () => app(ShuCalculationService::class)
        ->calculateShu($this->cooperative->id, 2026, '2026-01-01', '2026-12-31');
});

it('menolak hitung SHU bila SHU tahun sebelumnya masih belum dibagikan', function (string $status): void {
    ($this->earlier)($status, 5_000_000);

    expect($this->calculate)->toThrow(Exception::class, 'SHU tahun 2025 masih berstatus '.$status);
    expect(ShuPeriod::where('period_year', 2026)->exists())->toBeFalse();
})->with(['calculated', 'draft']);

it('tidak menghalangi bila tahun sebelumnya sudah dibagikan, rugi, atau ditutup', function (string $status, float $shu): void {
    ($this->earlier)($status, $shu);

    // Lolos penjaga periode lama; boleh gagal di pemeriksaan berikutnya, tetapi bukan karena SHU tahun lalu.
    $message = '';

    try {
        ($this->calculate)();
    } catch (Throwable $e) {
        $message = $e->getMessage();
    }

    expect($message)->not->toContain('belum dibagikan');
})->with([
    'sudah dibagikan' => ['distributed', 5_000_000],
    'rugi' => ['calculated', -2_000_000],
    'ditutup' => ['closed', 5_000_000],
]);

it('menolak hitung ulang periode bila ada tahun sebelumnya yang belum dibagikan', function (): void {
    ($this->earlier)('calculated', 5_000_000);

    $current = ShuPeriod::create([
        'cooperative_id' => $this->cooperative->id, 'period_year' => 2026,
        'period_start_date' => '2026-01-01', 'period_end_date' => '2026-12-31',
        'shu_amount' => 1_000_000, 'status' => 'calculated',
    ]);

    expect(fn () => app(ShuCalculationService::class)->recalculateShu($current))
        ->toThrow(Exception::class, 'SHU tahun 2025');
});
