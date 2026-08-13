<?php

use App\Enums\CooperativeType;
use App\Jobs\ProcessSimkopdesOutbox;
use App\Models\Cooperative;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Simkopdes\SimkopdesCooperativeSyncService;
use App\Services\Simkopdes\SimkopdesCrypto;
use App\Services\Simkopdes\SimkopdesHttpClient;
use App\Services\Simkopdes\SimkopdesOutboxService;
use App\Services\Simkopdes\SimkopdesResponseDecoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'simkopdes.enabled' => true,
        'simkopdes.base_url' => 'https://dev.api.merahputih.kop.id',
        'simkopdes.customer_identification_number' => 'CIN-TRX',
        'simkopdes.secret_key' => '1a2b3c4d5e6f7g8h9i0j1k2l3m4n5o6p',
        'simkopdes.secret_key_iv' => '1234567890abcdef',
        'simkopdes.http.retry_delays_ms' => [0],
        'simkopdes.auth.token_cache_key' => 'test:simkopdes:trx:'.uniqid(),
        'simkopdes.endpoints.technology_provider_member_auth' => '/api/technology-provider-member/auth',
        'simkopdes.endpoints.sync_product_transaction' => '/api/technology-provider-member/sync-technology-provider-product-transaction',
    ]);

    DB::statement('SET FOREIGN_KEY_CHECKS=0');
});

function createProductTransactionFixture(): Cooperative
{
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Produk',
        'slug' => 'koperasi-produk-trx',
        'nik' => '6300000000220',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::KDKMP->value,
    ]);

    $store = Store::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Toko',
        'slug' => 'toko-trx-fixture',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    $product = Product::create([
        'cooperative_id' => $cooperative->id,
        'store_id' => $store->id,
        'name' => 'LPG 3 KG',
        'slug' => 'lpg-3kg-trx',
        'sku' => 'LPG3',
        'barcode' => 'QWERTY-12345',
        'simkopdes_product_code' => 'SKU999999999',
        'unit' => 'pcs',
        'purchase_price' => 15000,
        'selling_price' => 20000,
        'stock_quantity' => 100,
        'is_active' => true,
    ]);

    $transaction = PosTransaction::create([
        'transaction_number' => 'TRX-'.uniqid(),
        'store_id' => $store->id,
        'cooperative_id' => $cooperative->id,
        'cashier_id' => $user->id,
        'payment_method_id' => $paymentMethod->id,
        'subtotal' => 40000,
        'total_amount' => 40000,
        'transaction_date' => '2026-01-20',
        'status' => 'completed',
    ]);

    PosTransactionDetail::create([
        'pos_transaction_id' => $transaction->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'sku' => $product->sku,
        'quantity' => 2,
        'unit_price' => 20000,
        'cost_price' => 15000,
        'conversion_factor' => 1,
        'subtotal' => 40000,
        'profit' => 10000,
    ]);

    return $cooperative;
}

it('enqueues product transaction outbox for completed sales', function (): void {
    $cooperative = createProductTransactionFixture();

    $outbox = app(SimkopdesOutboxService::class)->enqueueProductTransaction(
        $cooperative,
        Carbon::parse('2026-01-20'),
        Carbon::parse('2026-01-20'),
    );

    expect($outbox)->not->toBeNull()
        ->and($outbox->endpoint)->toBe('/api/technology-provider-member/sync-technology-provider-product-transaction')
        ->and($outbox->payload_json['nikop'])->toBe('6300000000220')
        ->and($outbox->payload_json['periode_transaksi_mulai'])->toBe('2026-01-20')
        ->and($outbox->payload_json['periode_transaksi_akhir'])->toBe('2026-01-20')
        ->and($outbox->payload_json['laporan_transaksi'][0]['kode_produk_terstandarisasi'])->toBe('SKU999999999')
        ->and($outbox->payload_json['laporan_transaksi'][0]['nilai_transaksi_produk'])->toBe(40000)
        ->and($outbox->payload_json['laporan_transaksi'][0]['volume_transaksi_produk'])->toBe(2)
        ->and($outbox->payload_json['laporan_transaksi'][0]['internal_tp_kode_produk'])->toBe('QWERTY-12345');
});

it('posts encrypted product transaction payload via outbox job', function (): void {
    $crypto = new SimkopdesCrypto(
        (string) config('simkopdes.secret_key'),
        (string) config('simkopdes.secret_key_iv'),
    );

    $capturedCiphertext = null;

    Http::fake(function ($request) use (&$capturedCiphertext) {
        if (str_contains($request->url(), '/auth')) {
            return Http::response(['message' => 'Success', 'token' => 'token-trx'], 200);
        }

        $capturedCiphertext = $request->data()['data'] ?? null;

        return Http::response(['message' => 'Success', 'data' => []], 200);
    });

    $cooperative = createProductTransactionFixture();
    $outbox = app(SimkopdesOutboxService::class)->enqueueProductTransaction(
        $cooperative,
        Carbon::parse('2026-01-20'),
        Carbon::parse('2026-01-20'),
    );

    expect($outbox)->not->toBeNull();

    $job = new ProcessSimkopdesOutbox($outbox->id);
    $job->handle(
        app(SimkopdesHttpClient::class),
        app(SimkopdesResponseDecoder::class),
        app(SimkopdesCooperativeSyncService::class),
    );

    expect($capturedCiphertext)->toBeString()->not->toBeEmpty();

    $decoded = $crypto->decryptJson((string) $capturedCiphertext);

    expect($decoded['nikop'])->toBe('6300000000220')
        ->and($decoded['laporan_transaksi'][0]['internal_tp_nama_produk'])->toBe('LPG 3 KG');

    $outbox->refresh();
    expect($outbox->status)->toBe('sent');
});

it('returns null when no completed transactions exist for the period', function (): void {
    $cooperative = createProductTransactionFixture();

    $outbox = app(SimkopdesOutboxService::class)->enqueueProductTransaction(
        $cooperative,
        Carbon::parse('2026-02-01'),
        Carbon::parse('2026-02-01'),
    );

    expect($outbox)->toBeNull();
});
