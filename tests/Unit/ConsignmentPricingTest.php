<?php

use App\Enums\ConsignmentCategory;
use App\Enums\ConsignmentScheme;
use App\Models\Product;
use App\Support\ConsignmentPricing;
use App\Support\ConsignmentQuantity;
use Carbon\CarbonImmutable;

it('menghitung hak penitip menurut skemanya', function (ConsignmentScheme $scheme, float $value, float $normal, float $units, float $expected) {
    expect(ConsignmentPricing::payable($scheme, $value, $normal, $units))->toBe($expected);
})->with([
    'selisih harga, satu bungkus' => [ConsignmentScheme::Margin, 10000, 12000, 1, 10000.0],
    'selisih harga, satu dus isi 12' => [ConsignmentScheme::Margin, 10000, 140000, 12, 120000.0],
    'komisi 10%' => [ConsignmentScheme::Percent, 10, 12000, 1, 10800.0],
    'komisi 12,5% dibulatkan ke rupiah' => [ConsignmentScheme::Percent, 12.5, 9999, 1, 8749.0],
    'komisi Rp1.500 per barang' => [ConsignmentScheme::Nominal, 1500, 36000, 3, 31500.0],
    'timbangan 1,25 kg' => [ConsignmentScheme::Margin, 10000, 15000, 1.25, 12500.0],
]);

it('membebankan diskon ke barang koperasi dulu, lalu ke bagian koperasi pada barang titipan', function () {
    $lines = [
        ['subtotal' => 5000.0, 'payable' => null],
        ['subtotal' => 12000.0, 'payable' => 10000.0],
        ['subtotal' => 24000.0, 'payable' => 20000.0],
    ];

    expect(ConsignmentPricing::allocateDiscount($lines, 4000))->toBe(['allocations' => [0.0, 0.0, 0.0], 'excess' => 0.0])
        ->and(ConsignmentPricing::allocateDiscount($lines, 8000))->toBe(['allocations' => [0.0, 1000.0, 2000.0], 'excess' => 0.0])
        ->and(ConsignmentPricing::allocateDiscount($lines, 11500))->toBe(['allocations' => [0.0, 2000.0, 4000.0], 'excess' => 500.0]);
});

it('tidak kehilangan satu sen pun saat membagi diskon dan memecah nilai', function () {
    $lines = array_map(fn (float $subtotal): array => ['subtotal' => $subtotal, 'payable' => $subtotal - 777], [3333.0, 7001.0, 9999.0]);
    $shared = ConsignmentPricing::allocateDiscount($lines, 1000);

    expect(round(array_sum($shared['allocations']), 2))->toBe(1000.0)
        ->and($shared['excess'])->toBe(0.0)
        ->and(round(array_sum(ConsignmentPricing::split(10000, [1, 1, 1])), 2))->toBe(10000.0)
        ->and(ConsignmentPricing::split(10000, [1, 1, 1]))->toBe([3333.33, 3333.33, 3333.34]);
});

it('menghitung harga timbangan dari berat dalam gram', function () {
    expect(ConsignmentPricing::weighedPrice(12000, 1250))->toBe(15000.0)
        ->and(ConsignmentPricing::weighedPrice(12500, 333))->toBe(4163.0);
});

it('membaca dan menampilkan jumlah barang satuan dan timbangan', function () {
    $piece = new Product(['unit' => 'bungkus', 'is_weighed' => false]);
    $weighed = new Product(['unit' => 'kg', 'is_weighed' => true]);

    expect(ConsignmentQuantity::fromInput($piece, '30'))->toBe(30)
        ->and(ConsignmentQuantity::fromInput($piece, '1,5'))->toBeNull()
        ->and(ConsignmentQuantity::fromInput($piece, 'dua'))->toBeNull()
        ->and(ConsignmentQuantity::fromInput($weighed, '1,25'))->toBe(1250)
        ->and(ConsignmentQuantity::fromInput($weighed, 0.0005))->toBeNull()
        ->and(ConsignmentQuantity::format($piece, 1200))->toBe('1.200 bungkus')
        ->and(ConsignmentQuantity::format($weighed, 1250))->toBe('1,25 kg')
        ->and(ConsignmentQuantity::format($weighed, 500))->toBe('0,5 kg');
});

it('menentukan akhir periode menurut jenis barang', function (ConsignmentCategory $category, string $since, bool $counted, string $expected) {
    expect($category->periodEndAfter(CarbonImmutable::parse($since), $counted)->toDateString())->toBe($expected);
})->with([
    'makanan basah: hari itu juga' => [ConsignmentCategory::WetFood, '2026-12-23', false, '2026-12-23'],
    'makanan basah sesudah dihitung: besok' => [ConsignmentCategory::WetFood, '2026-12-23', true, '2026-12-24'],
    'makanan kemasan: Minggu' => [ConsignmentCategory::PackagedFood, '2026-12-23', false, '2026-12-27'],
    'makanan kemasan dihitung hari Minggu: Minggu depan' => [ConsignmentCategory::PackagedFood, '2026-12-27', true, '2027-01-03'],
    'hasil tani: Minggu' => [ConsignmentCategory::Farm, '2026-12-27', false, '2026-12-27'],
    'kerajinan: akhir bulan' => [ConsignmentCategory::Craft, '2026-12-23', false, '2026-12-31'],
    'kerajinan dihitung akhir bulan: bulan depan' => [ConsignmentCategory::Craft, '2026-12-31', true, '2027-01-31'],
]);

it('membaca jumlah seperti yang diketik petugas', function (bool $weighed, string $typed, ?int $expected) {
    expect(ConsignmentQuantity::fromInput(new Product(['is_weighed' => $weighed]), $typed))->toBe($expected);
})->with([
    'seribu dengan titik' => [false, '1.000', 1000],
    'sejuta dengan titik' => [false, '1.000.000', 1000000],
    'tanpa titik' => [false, ' 1000 ', 1000],
    'pecahan per buah ditolak' => [false, '1,5', null],
    'titik yang bukan ribuan ditolak' => [false, '1.5', null],
    'koma tiga angka tidak ditebak' => [false, '1,000', null],
    'berat dengan koma' => [true, '1,25', 1250],
    'berat dengan titik' => [true, '1.25', 1250],
    'berat ribuan dan koma' => [true, '1.250,5', 1250500],
    'lebih halus dari satu gram ditolak' => [true, '1,2345', null],
    'tulisan ilmiah ditolak' => [true, '1e3', null],
    'minus ditolak' => [false, '-3', null],
    'angka kelewat panjang ditolak' => [false, '99999999999999', null],
]);
