<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-order-'.uniqid(),
        'name' => 'Koperasi Order',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Order',
        'member_number' => 'M-ORDER-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Order',
        'slug' => 'toko-order',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Beras 5kg',
        'slug' => 'beras-5kg',
        'sku' => 'BR5',
        'unit' => 'pcs',
        'type' => 'grocery',
        'purchase_price' => 50000,
        'selling_price' => 65000,
        'stock_quantity' => 20,
        'is_active' => true,
    ]);

    $this->paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer Manual',
        'type' => 'bank_transfer',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $this->order = Order::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'order_number' => 'ORD-CONTRACT-001',
        'subtotal' => 65000,
        'discount' => 0,
        'delivery_fee' => 0,
        'admin_fee' => 0,
        'total_amount' => 65000,
        'delivery_type' => 'pickup',
        'status' => 'pending',
        'payment_method_id' => $this->paymentMethod->id,
        'order_date' => '2026-07-20',
    ]);

    OrderDetail::create([
        'order_id' => $this->order->id,
        'product_id' => $this->product->id,
        'store_id' => $this->store->id,
        'product_name' => $this->product->name,
        'product_sku' => $this->product->sku,
        'unit_label' => 'pcs',
        'conversion_factor' => 1,
        'unit_price' => 65000,
        'quantity' => 1,
        'subtotal' => 65000,
        'cost_price' => 50000,
    ]);
});

it('mengunci kontrak daftar pesanan dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)->getJson('/api/orders');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'data' => [
                'orders' => [
                    [
                        'id',
                        'order_number',
                        'status',
                        'delivery_type',
                        'total_amount',
                        'product_types',
                        'order_date',
                        'created_at',
                    ],
                ],
            ],
            'meta' => [
                'pagination' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                    'from',
                    'to',
                ],
            ],
            'links' => [
                'first',
                'last',
                'prev',
                'next',
            ],
        ])
        ->assertJsonPath('data.orders.0.order_date', '2026-07-20')
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.pagination');

    expect($response->json('data.orders.0.created_at'))->toEndWith('Z');
});

it('mengunci kontrak detail pesanan', function () {
    $response = $this->actingAs($this->user)->getJson('/api/orders/'.$this->order->id);

    $response->assertSuccessful()
        ->assertJsonPath('data.order_number', 'ORD-CONTRACT-001')
        ->assertJsonPath('data.order_date', '2026-07-20')
        ->assertJsonStructure([
            'data' => [
                'id',
                'order_number',
                'status',
                'subtotal',
                'total_amount',
                'stores' => [
                    [
                        'store' => ['id', 'name', 'store_type'],
                        'items' => [
                            [
                                'product' => ['id', 'name', 'sku', 'type', 'images'],
                                'quantity',
                                'unit_price',
                                'subtotal',
                            ],
                        ],
                        'store_subtotal',
                    ],
                ],
                'payment_method' => ['id', 'name', 'type'],
                'created_at',
                'updated_at',
            ],
        ]);
});

it('mengunci code error pesanan tidak ditemukan', function () {
    $response = $this->actingAs($this->user)->getJson('/api/orders/999999');

    $response->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'order.not_found');
});

it('mengunci kontrak keranjang dan error code cart item', function () {
    $cartResponse = $this->actingAs($this->user)->getJson('/api/cart');

    $cartResponse->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'cart',
                'summary' => ['total_items', 'total_amount', 'total_stores'],
            ],
        ]);

    $addResponse = $this->actingAs($this->user)->postJson('/api/cart', [
        'product_id' => $this->product->id,
        'quantity' => 2,
    ]);

    $addResponse->assertCreated()
        ->assertJsonPath('data.cart_item.product.id', $this->product->id)
        ->assertJsonPath('data.cart_item.quantity', 2)
        ->assertJsonStructure([
            'data' => [
                'cart_item' => [
                    'id',
                    'product' => ['id', 'name', 'selling_price', 'effective_price'],
                    'quantity',
                    'product_unit',
                    'unit_price',
                    'total_price',
                ],
            ],
        ]);

    $cartItemId = $addResponse->json('data.cart_item.id');

    $this->actingAs($this->user)
        ->putJson('/api/cart/'.$cartItemId, ['quantity' => 3])
        ->assertSuccessful()
        ->assertJsonPath('data.cart_item.quantity', 3);

    $listWithItem = $this->actingAs($this->user)->getJson('/api/cart');
    $listWithItem->assertSuccessful()
        ->assertJsonPath('data.summary.total_items', 3)
        ->assertJsonPath('data.cart.0.store.id', $this->store->id)
        ->assertJsonStructure([
            'data' => [
                'cart' => [[
                    'store' => ['id', 'name', 'slug', 'store_type', 'logo'],
                    'items' => [[
                        'id',
                        'product' => ['id', 'sku', 'name', 'type', 'images'],
                        'quantity',
                        'unit_price',
                        'total_price',
                        'is_available',
                        'max_quantity',
                        'created_at',
                    ]],
                    'store_total',
                ]],
            ],
        ]);

    $missingItemResponse = $this->actingAs($this->user)->deleteJson('/api/cart/999999');

    $missingItemResponse->assertNotFound()
        ->assertJsonPath('code', 'order.cart_item_not_found');
});

it('mengunci validation_failed saat tambah cart tanpa payload', function () {
    $response = $this->actingAs($this->user)->postJson('/api/cart', []);

    $response->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['product_id', 'quantity']]);
});

it('membatalkan pesanan pending, mengembalikan stok, dan mengunci envelope cancel', function () {
    $response = $this->actingAs($this->user)
        ->putJson('/api/orders/'.$this->order->id.'/cancel', [
            'cancellation_reason' => 'Berubah pikiran',
        ]);

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.id', $this->order->id)
        ->assertJsonPath('data.order_number', 'ORD-CONTRACT-001')
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.cancellation_reason', 'Berubah pikiran')
        ->assertJsonMissingPath('data.completed_date');

    $freshOrder = $this->order->fresh();

    expect($freshOrder->status)->toBe('cancelled');
    expect($freshOrder->stock_restored_at)->not->toBeNull();
    expect((int) $this->product->fresh()->stock_quantity)->toBe(21);
});

it('memakai alasan default saat cancel tanpa cancellation_reason', function () {
    $this->actingAs($this->user)
        ->putJson('/api/orders/'.$this->order->id.'/cancel')
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.cancellation_reason', 'Dibatalkan oleh anggota');
});

it('mengunci code error order.cannot_cancel saat pesanan sudah diproses', function () {
    $this->order->updateQuietly(['status' => 'processed']);

    $this->actingAs($this->user)
        ->putJson('/api/orders/'.$this->order->id.'/cancel')
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'order.cannot_cancel');

    expect((int) $this->product->fresh()->stock_quantity)->toBe(20);
});

it('mengunci code error order.not_found saat cancel pesanan orang lain / tidak ada', function () {
    $this->actingAs($this->user)
        ->putJson('/api/orders/999999/cancel')
        ->assertNotFound()
        ->assertJsonPath('code', 'order.not_found');
});

it('mengonfirmasi pesanan delivered menjadi completed dengan completed_date Y-m-d', function () {
    $this->order->updateQuietly(['status' => 'delivered']);

    $response = $this->actingAs($this->user)
        ->putJson('/api/orders/'.$this->order->id.'/confirm-delivery');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.id', $this->order->id)
        ->assertJsonPath('data.order_number', 'ORD-CONTRACT-001')
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.completed_date', now()->format('Y-m-d'))
        ->assertJsonMissingPath('data.cancellation_reason');

    expect($this->order->fresh()->status)->toBe('completed');
});

it('confirm-delivery idempotent saat pesanan sudah completed', function () {
    $this->order->updateQuietly([
        'status' => 'completed',
        'completed_date' => '2026-07-19',
    ]);

    $this->actingAs($this->user)
        ->putJson('/api/orders/'.$this->order->id.'/confirm-delivery')
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.completed_date', '2026-07-19');

    expect($this->order->fresh()->completed_date->format('Y-m-d'))->toBe('2026-07-19');
});

it('mengunci validation_failed calculate-shipping tanpa field wajib', function () {
    $this->actingAs($this->user)
        ->postJson('/api/orders/calculate-shipping', [])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors(['store_id']);
});

it('mengunci code error confirm-delivery tidak valid', function () {
    $this->actingAs($this->user)
        ->putJson('/api/orders/'.$this->order->id.'/confirm-delivery')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'order.cannot_confirm_delivery');

    $this->actingAs($this->user)
        ->putJson('/api/orders/999999/confirm-delivery')
        ->assertNotFound()
        ->assertJsonPath('code', 'order.not_found');
});

it('menolak filter list order/cart yang tidak valid dengan validation_failed', function () {
    $this->actingAs($this->user)
        ->getJson('/api/orders?status=invalid&per_page=0')
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors(['status', 'per_page']);

    $this->actingAs($this->user)
        ->getJson('/api/cart?type=invalid-type')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors(['type.0']);
});

/**
 * @param  array<int, string>  $productNames
 */
function createSearchableOrder(object $test, string $orderNumber, float $totalAmount, array $productNames, ?PaymentMethod $paymentMethod = null): Order
{
    $order = Order::create([
        'cooperative_id' => $test->cooperative->id,
        'member_id' => $test->member->id,
        'order_number' => $orderNumber,
        'subtotal' => $totalAmount,
        'discount' => 0,
        'delivery_fee' => 0,
        'admin_fee' => 0,
        'total_amount' => $totalAmount,
        'delivery_type' => 'pickup',
        'status' => 'pending',
        'payment_method_id' => ($paymentMethod ?? $test->paymentMethod)->id,
        'order_date' => '2026-07-21',
    ]);

    foreach ($productNames as $productName) {
        OrderDetail::create([
            'order_id' => $order->id,
            'product_id' => $test->product->id,
            'store_id' => $test->store->id,
            'product_name' => $productName,
            'product_sku' => $test->product->sku,
            'unit_label' => 'pcs',
            'conversion_factor' => 1,
            'unit_price' => 1000,
            'quantity' => 1,
            'subtotal' => 1000,
            'cost_price' => 500,
        ]);
    }

    return $order;
}

it('mengirim items_summary berisi dua nama produk pertama dan sisa jumlahnya', function () {
    $order = createSearchableOrder($this, 'ORD-SUMMARY-001', 130000, [
        'Beras Premium',
        'Minyak Sania',
        'Gula Pasir',
        'Minyak Sania',
        'Telur Ayam',
    ]);

    $orders = collect($this->actingAs($this->user)->getJson('/api/orders')->assertSuccessful()->json('data.orders'))
        ->keyBy('id');

    expect($orders[$order->id]['items_summary'])->toBe('Beras Premium, Minyak Sania +2')
        ->and($orders[$this->order->id]['items_summary'])->toBe('Beras 5kg');
});

it('mencari pesanan berdasarkan nama produk, nomor pesanan, dan metode bayar', function () {
    $qris = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'QRIS',
        'type' => 'qris',
        'is_active' => true,
        'requires_proof' => false,
    ]);
    $order = createSearchableOrder($this, 'ORD-T303-XYZ', 130000, ['Minyak Sania'], $qris);

    foreach (['minyak', 'T303', 'qris'] as $keyword) {
        $this->actingAs($this->user)
            ->getJson('/api/orders?search='.urlencode($keyword))
            ->assertSuccessful()
            ->assertJsonCount(1, 'data.orders')
            ->assertJsonPath('data.orders.0.id', $order->id)
            ->assertJsonPath('meta.pagination.total', 1);
    }
});

it('mencari pesanan berdasarkan nominal total dalam berbagai format', function (string $keyword) {
    $order = createSearchableOrder($this, 'ORD-NOMINAL-001', 130000, ['Minyak Sania']);

    $this->actingAs($this->user)
        ->getJson('/api/orders?search='.urlencode($keyword))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.orders')
        ->assertJsonPath('data.orders.0.id', $order->id);
})->with(['130000', '130.000', 'Rp 130.000', 'Rp130.000,00', '130']);

it('mencocokkan sebagian nominal dengan semua total yang mengandungnya', function () {
    $first = createSearchableOrder($this, 'ORD-NOMINAL-001', 130000, ['Minyak Sania']);
    $second = createSearchableOrder($this, 'ORD-NOMINAL-002', 21300, ['Gula Pasir']);

    $ids = collect($this->actingAs($this->user)->getJson('/api/orders?search=130')->assertSuccessful()->json('data.orders'))
        ->pluck('id')
        ->sort()
        ->values()
        ->all();

    expect($ids)->toBe(collect([$first->id, $second->id])->sort()->values()->all());
});

it('tidak menganggap kata kunci berhuruf sebagai nominal', function () {
    createSearchableOrder($this, 'ORD-NOMINAL-001', 303000, ['Minyak Sania']);

    $this->actingAs($this->user)
        ->getJson('/api/orders?search=T303')
        ->assertSuccessful()
        ->assertJsonCount(0, 'data.orders');
});

it('mengembalikan semua pesanan saat search kosong', function () {
    createSearchableOrder($this, 'ORD-NOMINAL-001', 130000, ['Minyak Sania']);

    $this->actingAs($this->user)
        ->getJson('/api/orders?search=')
        ->assertSuccessful()
        ->assertJsonCount(2, 'data.orders');
});
