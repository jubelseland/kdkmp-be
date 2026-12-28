<?php

use App\Enums\ConsignmentScheme;
use App\Models\ProductUnit;
use App\Models\ProductUnitTier;
use App\Support\ConsignmentPricing;

/**
 * Hitungan kasir offline (JS) harus sama dengan server (PHP), karena transaksi offline dikirim
 * dengan harga hasil hitungan JS lalu diperiksa ulang server.
 */
function offlineMath(string $script): mixed
{
    $file = tempnam(sys_get_temp_dir(), 'posmath').'.js';
    // Dimuat lewat Function karena package.json proyek bertipe ESM, sedangkan berkas ini skrip browser biasa.
    file_put_contents($file, 'const mod = { exports: {} }; new Function("module", require("fs").readFileSync('.json_encode(public_path('js/pos-offline-math.js')).", \"utf8\"))(mod); const m = mod.exports; console.log(JSON.stringify($script));");

    $output = shell_exec('node '.escapeshellarg($file).' 2>&1');
    @unlink($file);

    return json_decode((string) $output, true);
}

beforeEach(function () {
    if (trim((string) shell_exec('node --version 2>&1')) === '' || ! str_starts_with(trim((string) shell_exec('node --version 2>&1')), 'v')) {
        $this->markTestSkipped('Node tidak tersedia');
    }
});

it('menghitung harga bertingkat sama dengan ProductUnit::effectivePrice', function (int $quantity) {
    $unit = new ProductUnit(['selling_price' => 10000]);
    $unit->setRelation('tiers', collect([
        new ProductUnitTier(['min_quantity' => 5, 'price' => 9000]),
        new ProductUnitTier(['min_quantity' => 10, 'price' => 8000]),
    ]));

    $js = offlineMath('m.effectivePrice({selling_price: 10000, tiers: [{min_quantity: 5, price: 9000}, {min_quantity: 10, price: 8000}]}, '.$quantity.')');

    expect((float) $js)->toBe($unit->effectivePrice($quantity, null));
})->with([1, 4, 5, 9, 10, 25]);

it('menghitung diskon transaksi seperti Pos::resolveDiscountFromInputs', function (string $percent, string $amount, float $discount, ?float $percentage, float $grand) {
    $result = offlineMath('m.cartTotals([{unit_price: 12500, quantity: 3}, {unit_price: 3333, quantity: 1}], '.json_encode($percent).', '.json_encode($amount).')');

    expect($result['subtotal'])->toBe(40833)
        ->and((float) $result['discountAmount'])->toBe($discount)
        ->and($result['discountPercentage'])->toEqual($percentage)
        ->and((float) $result['grandTotal'])->toBe($grand);
})->with([
    'tanpa diskon' => ['', '', 0.0, null, 40833.0],
    'persen dibulatkan ke rupiah' => ['10', '', 4083.0, 10.0, 36750.0],
    'persen koma' => ['2,5', '', 1021.0, 2.5, 39812.0],
    'nominal mengalahkan persen' => ['50', '5.000', 5000.0, 12.24, 35833.0],
    'nominal melebihi subtotal' => ['', '99.999.999', 40833.0, 100.0, 0.0],
    'persen lebih dari 100' => ['150', '', 40833.0, 100.0, 0.0],
]);

it('memakai harga anggota sama dengan ProductUnit::effectivePrice', function (int $quantity, bool $isMember) {
    $unit = new ProductUnit(['selling_price' => 10000, 'member_selling_price' => 9500]);
    $unit->setRelation('tiers', collect([
        new ProductUnitTier(['min_quantity' => 5, 'price' => 9000, 'member_price' => 8500]),
        new ProductUnitTier(['min_quantity' => 10, 'price' => 8000]),
    ]));

    $js = offlineMath('m.effectivePrice({selling_price: 10000, member_selling_price: 9500, tiers: [{min_quantity: 5, price: 9000, member_price: 8500}, {min_quantity: 10, price: 8000, member_price: null}]}, '.$quantity.', '.($isMember ? 'true' : 'false').')');

    expect((float) $js)->toBe($unit->effectivePrice($quantity, $isMember ? 1 : null));
})->with([
    'satuan umum' => [1, false],
    'satuan anggota' => [1, true],
    'tier anggota' => [6, true],
    'tier umum' => [6, false],
    'tier tanpa harga anggota' => [12, true],
]);

it('menghitung hak penitip sama dengan ConsignmentPricing', function (string $scheme, float $value, float $normal, float $units) {
    $js = offlineMath("m.consignorPayable({scheme: '{$scheme}', value: {$value}}, {$normal}, {$units})");

    expect((float) $js)->toBe(ConsignmentPricing::payable(ConsignmentScheme::from($scheme), $value, $normal, $units));
})->with([
    'harga dasar' => ['margin', 10000, 36000, 3],
    'komisi persen' => ['percent', 12.5, 33333, 3],
    'komisi rupiah' => ['nominal', 1500, 36000, 3],
    'timbangan' => ['margin', 8750, 12500, 1.255],
    'timbangan komisi persen' => ['percent', 10, 15687.5, 1.255],
]);

it('membatasi diskon di titik yang sama dengan server', function (float $discount) {
    $lines = [['subtotal' => 50000.0, 'payable' => null], ['subtotal' => 24000.0, 'payable' => 20000.0], ['subtotal' => 9000.0, 'payable' => 8500.0]];
    $max = (float) offlineMath('m.maxDiscount('.json_encode($lines).')');

    expect($discount > $max)->toBe(ConsignmentPricing::allocateDiscount($lines, $discount)['excess'] > 0);
})->with([0.0, 50000.0, 54500.0, 54501.0, 83000.0]);

it('membaca berat dan harga timbangan sama dengan server', function (string $input, ?int $grams) {
    expect(offlineMath('m.parseGrams('.json_encode($input).')'))->toBe($grams);

    if ($grams !== null) {
        expect((float) offlineMath("m.weighedPrice(12750, {$grams})"))->toBe(ConsignmentPricing::weighedPrice(12750, $grams));
    }
})->with([
    ['1,25', 1250], ['0.5', 500], ['2', 2000], ['0,001', 1], ['1,2345', null], ['0', null], ['', null], ['satu', null], ['-1', null],
]);
