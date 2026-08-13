<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Simkopdes\SimkopdesProductTransactionPayloadMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'simkopdes.enabled' => true,
        'simkopdes.fallback_unmapped_product_code' => 'SKU999999999',
    ]);

    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Transaksi',
        'slug' => 'koperasi-transaksi',
        'nik' => '6300000000220',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::KDKMP->value,
    ]);

    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Utama',
        'slug' => 'toko-utama-trx',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);
});

function createPosDetailFixture(array $coop, array $store, int $cashierId, array $detail, string $date = '2026-01-15', string $status = 'completed'): PosTransactionDetail
{
    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $coop['id'],
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    $transaction = PosTransaction::create([
        'transaction_number' => 'TRX-'.uniqid(),
        'store_id' => $store['id'],
        'cooperative_id' => $coop['id'],
        'cashier_id' => $cashierId,
        'payment_method_id' => $paymentMethod->id,
        'subtotal' => $detail['subtotal'] ?? 0,
        'total_amount' => $detail['subtotal'] ?? 0,
        'transaction_date' => $date,
        'status' => $status,
    ]);

    return PosTransactionDetail::create(array_merge([
        'pos_transaction_id' => $transaction->id,
        'product_name' => 'Produk',
        'sku' => 'SKU-X',
        'quantity' => 1,
        'unit_price' => 0,
        'cost_price' => 1000,
        'conversion_factor' => 1,
        'subtotal' => 0,
        'profit' => 0,
    ], $detail));
}

it('aggregates value and base-unit volume per product', function (): void {
    $product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Air Mineral 600ml',
        'slug' => 'air-mineral-trx',
        'sku' => 'AM600',
        'barcode' => '899000111',
        'simkopdes_product_code' => 'SKU123456789',
        'unit' => 'pcs',
        'purchase_price' => 2000,
        'selling_price' => 4000,
        'stock_quantity' => 100,
        'is_active' => true,
    ]);

    // 15 pcs @ 4000 = 60000
    createPosDetailFixture(
        $this->cooperative->toArray(),
        $this->store->toArray(),
        $this->user->id,
        ['product_id' => $product->id, 'product_name' => $product->name, 'sku' => $product->sku, 'quantity' => 15, 'unit_price' => 4000, 'conversion_factor' => 1, 'subtotal' => 60000],
    );

    // 1 dus (24 pcs) @ 84000 = 84000
    createPosDetailFixture(
        $this->cooperative->toArray(),
        $this->store->toArray(),
        $this->user->id,
        ['product_id' => $product->id, 'product_name' => $product->name, 'sku' => $product->sku, 'quantity' => 1, 'unit_price' => 84000, 'conversion_factor' => 24, 'subtotal' => 84000],
    );

    $payload = (new SimkopdesProductTransactionPayloadMapper)->productTransaction(
        $this->cooperative,
        Carbon::parse('2026-01-15'),
        Carbon::parse('2026-01-15'),
    );

    expect($payload['nikop'])->toBe('6300000000220')
        ->and($payload['periode_transaksi_mulai'])->toBe('2026-01-15')
        ->and($payload['periode_transaksi_akhir'])->toBe('2026-01-15')
        ->and($payload['laporan_transaksi'])->toHaveCount(1);

    $row = $payload['laporan_transaksi'][0];

    expect($row['kode_produk_terstandarisasi'])->toBe('SKU123456789')
        ->and($row['nilai_transaksi_produk'])->toBe(144000)
        ->and($row['volume_transaksi_produk'])->toBe(39) // 15 + (1 * 24)
        ->and($row['internal_tp_kode_produk'])->toBe('899000111')
        ->and($row['internal_tp_nama_produk'])->toBe('Air Mineral 600ml')
        ->and($row['tanggal_transaksi'])->toMatch('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/');
});

it('falls back to SKU999999999 when product has no standardized code', function (): void {
    $product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Barang Lokal',
        'slug' => 'barang-lokal-trx',
        'sku' => 'LOC-1',
        'unit' => 'pcs',
        'purchase_price' => 1000,
        'selling_price' => 2000,
        'stock_quantity' => 50,
        'is_active' => true,
    ]);

    createPosDetailFixture(
        $this->cooperative->toArray(),
        $this->store->toArray(),
        $this->user->id,
        ['product_id' => $product->id, 'product_name' => $product->name, 'sku' => $product->sku, 'quantity' => 3, 'unit_price' => 2000, 'conversion_factor' => 1, 'subtotal' => 6000],
    );

    $payload = (new SimkopdesProductTransactionPayloadMapper)->productTransaction(
        $this->cooperative,
        Carbon::parse('2026-01-15'),
        Carbon::parse('2026-01-15'),
    );

    expect($payload['laporan_transaksi'][0]['kode_produk_terstandarisasi'])->toBe('SKU999999999')
        ->and($payload['laporan_transaksi'][0]['internal_tp_nama_produk'])->toBe('Barang Lokal');
});

it('ignores non-completed transactions and out-of-range dates', function (): void {
    $product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Produk A',
        'slug' => 'produk-a-trx',
        'sku' => 'PA-1',
        'unit' => 'pcs',
        'purchase_price' => 1000,
        'selling_price' => 5000,
        'stock_quantity' => 50,
        'is_active' => true,
    ]);

    // status cancelled -> ignored
    createPosDetailFixture(
        $this->cooperative->toArray(), $this->store->toArray(), $this->user->id,
        ['product_id' => $product->id, 'quantity' => 5, 'unit_price' => 5000, 'subtotal' => 25000],
        '2026-01-15', 'cancelled',
    );

    // out of range -> ignored
    createPosDetailFixture(
        $this->cooperative->toArray(), $this->store->toArray(), $this->user->id,
        ['product_id' => $product->id, 'quantity' => 5, 'unit_price' => 5000, 'subtotal' => 25000],
        '2026-01-10', 'completed',
    );

    $payload = (new SimkopdesProductTransactionPayloadMapper)->productTransaction(
        $this->cooperative,
        Carbon::parse('2026-01-15'),
        Carbon::parse('2026-01-15'),
    );

    expect($payload)->toBeNull();
});
