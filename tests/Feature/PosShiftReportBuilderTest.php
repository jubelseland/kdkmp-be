<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\PosShift;
use App\Models\Store;
use App\Models\User;
use App\Services\PosShiftReportBuilder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Rekap',
        'slug' => 'koperasi-rekap',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $store = Store::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Toko Rekap',
        'slug' => 'toko-rekap',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $cashier = User::factory()->create(['cooperative_id' => $cooperative->id, 'name' => 'Siti']);

    $this->shift = PosShift::factory()->create([
        'cooperative_id' => $cooperative->id,
        'store_id' => $store->id,
        'cashier_id' => $cashier->id,
        'status' => PosShift::STATUS_CLOSED,
        'open_lock' => null,
        'opened_at' => now()->setTime(8, 0),
        'closed_at' => now()->setTime(16, 5),
        'closed_by' => $cashier->id,
        'opening_cash' => 200000,
        'expected_cash' => 1000000,
        'counted_cash' => 990000,
        'cash_difference' => -10000,
        'closing_note' => 'Uang kembalian salah ke pembeli',
        'closing_summary' => [
            'transaction_count' => 12,
            'refunded_count' => 1,
            'cancelled_count' => 0,
            'gross_sales' => 1250000,
            'discount_total' => 15000,
            'cash_sales' => 800000,
            'non_cash_sales' => 450000,
            'opening_cash' => 200000,
            'expected_cash' => 1000000,
            'payment_methods' => [
                ['payment_method_id' => 1, 'name' => 'Tunai', 'is_cash' => true, 'count' => 8, 'total' => 800000],
                ['payment_method_id' => 2, 'name' => 'QRIS', 'is_cash' => false, 'count' => 4, 'total' => 450000],
            ],
        ],
    ]);
});

it('menyusun rekap tutup kasir selebar kertas 58mm', function () {
    $report = app(PosShiftReportBuilder::class)->build($this->shift);

    expect($report['title'])->toBe('REKAP TUTUP KASIR')
        ->and($report['store'])->toBe('Toko Rekap')
        ->and($report['lines'])->toContain(
            'Kasir                       Siti',
            'Transaksi                     12',
            'Retur                          1',
            'Penjualan              1.250.000',
            'Tunai (8)                800.000',
            'QRIS (4)                 450.000',
            'Uang seharusnya        1.000.000',
            'Uang dihitung            990.000',
            'Selisih                  -10.000',
            'Uang kembalian salah ke pembeli',
        );

    foreach ($report['lines'] as $line) {
        expect(mb_strlen($line))->toBeLessThanOrEqual(PosShiftReportBuilder::LINE_WIDTH);
    }
});

it('memotong label panjang agar nominal tetap terlihat', function () {
    $summary = $this->shift->closing_summary;
    $summary['payment_methods'][0]['name'] = 'Transfer Bank Rakyat Indonesia Cabang Desa';
    $this->shift->update(['closing_summary' => $summary]);

    $lines = app(PosShiftReportBuilder::class)->build($this->shift->fresh())['lines'];
    $line = collect($lines)->first(fn (string $line): bool => str_starts_with($line, 'Transfer'));

    expect($line)->toEndWith('800.000')
        ->and(mb_strlen($line))->toBe(PosShiftReportBuilder::LINE_WIDTH);
});
