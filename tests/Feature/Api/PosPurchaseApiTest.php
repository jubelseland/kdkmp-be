<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberReceivable;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-pos-'.uniqid(),
        'name' => 'Koperasi POS',
        'legal_number' => 'AHU-POS-001',
        'established_date' => '2020-01-15',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota POS',
        'member_number' => 'M-POS-001',
        'membership_status' => 'active',
        'gender' => 'male',
        'phone' => '081234567890',
    ]);

    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Kasir',
        'slug' => 'toko-kasir-'.uniqid(),
        'is_active' => true,
        'is_official' => true,
    ]);
    $this->cash = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
        'requires_proof' => false,
    ]);
    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Gula 1kg',
        'slug' => 'gula-pos-'.uniqid(),
        'sku' => 'GULA1',
        'unit' => 'pcs',
        'purchase_price' => 12000,
        'selling_price' => 15000,
        'stock_quantity' => 100,
        'is_active' => true,
    ]);
});

function makePosPurchase(array $overrides = [], bool $withItem = true): PosTransaction
{
    $test = test();
    $transaction = PosTransaction::create(array_merge([
        'cooperative_id' => $test->cooperative->id,
        'store_id' => $test->store->id,
        'member_id' => $test->member->id,
        'payment_method_id' => $test->cash->id,
        'cashier_id' => $test->user->id,
        'transaction_number' => 'TRX-POS-'.uniqid(),
        'subtotal' => 30000,
        'discount_amount' => 0,
        'total_amount' => 30000,
        'cash_received' => 50000,
        'change_amount' => 20000,
        'status' => 'completed',
        'transaction_date' => '2026-07-20',
    ], $overrides));

    if ($withItem) {
        PosTransactionDetail::create([
            'pos_transaction_id' => $transaction->id,
            'product_id' => $test->product->id,
            'product_name' => 'Gula 1kg',
            'sku' => 'GULA1',
            'unit_label' => 'pcs',
            'conversion_factor' => 1,
            'quantity' => 2,
            'unit_price' => 15000,
            'cost_price' => 12000,
            'discount_per_item' => 0,
            'subtotal' => 30000,
            'profit' => 6000,
        ]);
    }

    return $transaction;
}

it('menampilkan riwayat belanja kasir anggota dengan pagination', function () {
    makePosPurchase(['transaction_number' => 'TRX-POS-A', 'transaction_date' => '2026-07-19']);
    makePosPurchase(['transaction_number' => 'TRX-POS-B', 'transaction_date' => '2026-07-20']);

    $this->actingAs($this->user)->getJson('/api/v1/pos-purchases?per_page=1')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.purchases')
        ->assertJsonPath('data.purchases.0.transaction_number', 'TRX-POS-B')
        ->assertJsonPath('data.purchases.0.status_label', 'Selesai')
        ->assertJsonPath('data.purchases.0.items_count', 1)
        ->assertJsonPath('data.purchases.0.store.name', 'Toko Kasir')
        ->assertJsonPath('data.purchases.0.payment_method.name', 'Tunai')
        ->assertJsonPath('data.purchases.0.transaction_date', '2026-07-20')
        ->assertJsonPath('meta.pagination.total', 2)
        ->assertJsonMissingPath('data.purchases.0.cashier_id');
});

it('hanya menampilkan belanja milik anggota dan menyembunyikan yang dibatalkan', function () {
    makePosPurchase(['transaction_number' => 'TRX-POS-OK']);
    makePosPurchase(['transaction_number' => 'TRX-POS-BATAL', 'status' => 'cancelled']);
    makePosPurchase(['transaction_number' => 'TRX-POS-UMUM', 'member_id' => null]);

    $otherMember = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Anggota Lain',
        'member_number' => 'M-POS-002',
        'membership_status' => 'active',
        'phone' => '081200000009',
    ]);
    makePosPurchase(['transaction_number' => 'TRX-POS-LAIN', 'member_id' => $otherMember->id]);

    $this->actingAs($this->user)->getJson('/api/v1/pos-purchases')
        ->assertSuccessful()
        ->assertJsonPath('meta.pagination.total', 1)
        ->assertJsonPath('data.purchases.0.transaction_number', 'TRX-POS-OK');
});

it('memfilter status dan tanggal serta menolak filter tidak valid', function () {
    makePosPurchase(['transaction_number' => 'TRX-POS-SELESAI', 'transaction_date' => '2026-07-10']);
    makePosPurchase(['transaction_number' => 'TRX-POS-REFUND', 'status' => 'refunded', 'transaction_date' => '2026-07-20']);

    $this->actingAs($this->user)->getJson('/api/v1/pos-purchases?status=refunded')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.purchases')
        ->assertJsonPath('data.purchases.0.status_label', 'Dikembalikan');

    $this->actingAs($this->user)->getJson('/api/v1/pos-purchases?start_date=2026-07-15&end_date=2026-07-31')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.purchases')
        ->assertJsonPath('data.purchases.0.transaction_number', 'TRX-POS-REFUND');

    $this->actingAs($this->user)->getJson('/api/v1/pos-purchases?status=cancelled')
        ->assertUnprocessable()
        ->assertJsonStructure(['errors' => ['status']]);
});

it('menampilkan detail belanja beserta itemnya tanpa data internal', function () {
    $purchase = makePosPurchase(['transaction_number' => 'TRX-POS-DETAIL']);

    $this->actingAs($this->user)->getJson("/api/v1/pos-purchases/{$purchase->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.transaction_number', 'TRX-POS-DETAIL')
        ->assertJsonPath('data.total_amount', 30000)
        ->assertJsonPath('data.cash_received', 50000)
        ->assertJsonPath('data.change_amount', 20000)
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.product_name', 'Gula 1kg')
        ->assertJsonPath('data.items.0.quantity', 2)
        ->assertJsonPath('data.items.0.unit_price', 15000)
        ->assertJsonPath('data.items.0.subtotal', 30000)
        ->assertJsonMissingPath('data.items.0.cost_price')
        ->assertJsonMissingPath('data.items.0.profit');
});

it('menolak detail belanja milik orang lain atau yang dibatalkan', function () {
    $other = makePosPurchase(['transaction_number' => 'TRX-POS-X', 'member_id' => null]);
    $cancelled = makePosPurchase(['transaction_number' => 'TRX-POS-Y', 'status' => 'cancelled']);

    $this->actingAs($this->user)->getJson("/api/v1/pos-purchases/{$other->id}")
        ->assertNotFound()
        ->assertJsonPath('code', 'pos_purchase.not_found');

    $this->actingAs($this->user)->getJson("/api/v1/pos-purchases/{$cancelled->id}")
        ->assertNotFound();
});

it('menyertakan status piutang untuk belanja kredit', function () {
    $purchase = makePosPurchase(['transaction_number' => 'TRX-POS-KREDIT']);
    MemberReceivable::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'member_id' => $this->member->id,
        'pos_transaction_id' => $purchase->id,
        'transaction_date' => '2026-07-20',
        'due_date' => now()->addDays(10)->toDateString(),
        'amount' => 30000,
        'paid_amount' => 10000,
        'outstanding_amount' => 20000,
        'status' => MemberReceivable::STATUS_OPEN,
    ]);

    $this->actingAs($this->user)->getJson("/api/v1/pos-purchases/{$purchase->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.receivable.status', 'open')
        ->assertJsonPath('data.receivable.status_label', 'Terbuka')
        ->assertJsonPath('data.receivable.outstanding_amount', 20000);
});

it('menolak akses tanpa login', function () {
    $this->getJson('/api/v1/pos-purchases')->assertUnauthorized();
});
