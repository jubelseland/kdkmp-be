<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\Pos as PosPage;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Support\PermissionTeam;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function syncCooperative(string $slug): Cooperative
{
    return Cooperative::create([
        'name' => "Koperasi {$slug}",
        'slug' => $slug,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
}

function syncStore(Cooperative $cooperative): Store
{
    return Store::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Toko '.$cooperative->slug,
        'slug' => 'toko-'.$cooperative->slug,
        'is_active' => true,
        'is_official' => true,
    ]);
}

function syncProduct(Cooperative $cooperative, Store $store, int $stock = 10, string $name = 'Beras'): Product
{
    $product = Product::create([
        'cooperative_id' => $cooperative->id,
        'store_id' => $store->id,
        'sku' => 'SKU-'.Str::random(6),
        'name' => $name,
        'slug' => Str::slug($name).'-'.Str::random(4),
        'purchase_price' => 10000,
        'selling_price' => 15000,
        'unit' => 'pcs',
        'stock_quantity' => $stock,
        'is_active' => true,
    ]);

    if ($stock > 0) {
        ProductStockLayer::create([
            'product_id' => $product->id,
            'cooperative_id' => $cooperative->id,
            'quantity_remaining' => $stock,
            'unit_cost' => 10000,
            'opened_at' => now(),
        ]);
    }

    return $product;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function syncPayload(Product $product, PaymentMethod $method, array $overrides = []): array
{
    return [
        'uuid' => (string) Str::uuid(),
        'number' => 'OFF-261203-AB12-001',
        'created_at' => now()->subHour()->getTimestampMs(),
        'payment_method_id' => $method->id,
        'discount_percentage' => null,
        'discount_amount' => 0,
        'cash_received' => 50000,
        'items' => [
            ['product_id' => $product->id, 'product_unit_id' => null, 'quantity' => 2, 'unit_price' => 15000],
        ],
        ...$overrides,
    ];
}

beforeEach(function () {
    $this->cooperative = syncCooperative('koperasi-sync');
    $this->store = syncStore($this->cooperative);
    $this->product = syncProduct($this->cooperative, $this->store);
    $this->cash = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    $this->cashier = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Permission::firstOrCreate(['name' => PosPage::SHIELD_PERMISSION, 'guard_name' => 'web']);
    $role = Role::findOrCreate('kasir-sync-test', 'web');
    $role->givePermissionTo(PosPage::SHIELD_PERMISSION);
    PermissionTeam::syncUserRoles($this->cashier, [$role->id]);
    PermissionTeam::activate((int) $this->cooperative->id);
    $this->cashier->unsetRelation('roles');

    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('menyimpan transaksi offline lengkap dengan rincian, stok FIFO, dan penanda offline', function () {
    $payload = syncPayload($this->product, $this->cash);

    $this->actingAs($this->cashier)
        ->postJson(route('pos.offline-transactions.store'), $payload)
        ->assertCreated()
        ->assertJsonPath('status', 'created');

    $transaction = PosTransaction::with('details')->sole();

    expect($transaction->cooperative_id)->toBe($this->cooperative->id)
        ->and($transaction->cashier_id)->toBe($this->cashier->id)
        ->and($transaction->offline_uuid)->toBe($payload['uuid'])
        ->and($transaction->offline_number)->toBe('OFF-261203-AB12-001')
        ->and($transaction->transaction_number)->not->toStartWith('OFF-')
        ->and((float) $transaction->subtotal)->toBe(30000.0)
        ->and((float) $transaction->total_amount)->toBe(30000.0)
        ->and((float) $transaction->change_amount)->toBe(20000.0)
        ->and($transaction->details)->toHaveCount(1)
        ->and((float) $transaction->details->first()->cost_price)->toBe(10000.0)
        ->and($this->product->fresh()->stock_quantity)->toBe(8)
        // Catatan hanya boleh soal jurnal (tes ini tanpa bagan akun), bukan stok atau harga.
        ->and((string) $transaction->review_note)->not->toContain('Stok')->not->toContain('Harga');
});

it('tidak membuat transaksi ganda saat UUID yang sama dikirim ulang', function () {
    $payload = syncPayload($this->product, $this->cash);

    $this->actingAs($this->cashier)->postJson(route('pos.offline-transactions.store'), $payload)->assertCreated();

    $this->postJson(route('pos.offline-transactions.store'), $payload)
        ->assertOk()
        ->assertJsonPath('status', 'duplicate');

    expect(PosTransaction::count())->toBe(1)
        ->and($this->product->fresh()->stock_quantity)->toBe(8);
});

it('menerima penjualan melebihi stok, mengosongkan stok, dan memberi catatan peninjauan', function () {
    $product = syncProduct($this->cooperative, $this->store, 2, 'Gula');

    $this->actingAs($this->cashier)
        ->postJson(route('pos.offline-transactions.store'), syncPayload($product, $this->cash, [
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'unit_price' => 15000]],
            'cash_received' => 100000,
        ]))
        ->assertCreated()
        ->assertJsonPath('needs_review', true);

    expect($product->fresh()->stock_quantity)->toBe(0)
        ->and(PosTransaction::sole()->review_note)->toContain('Stok «Gula» kurang 3 unit');
});

it('mencatat selisih harga dengan master tetapi memakai harga yang dibebankan kasir', function () {
    $this->actingAs($this->cashier)
        ->postJson(route('pos.offline-transactions.store'), syncPayload($this->product, $this->cash, [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 12000]],
        ]))
        ->assertCreated()
        ->assertJsonPath('needs_review', true);

    $transaction = PosTransaction::sole();

    expect((float) $transaction->total_amount)->toBe(12000.0)
        ->and($transaction->review_note)->toContain('harga master Rp15.000');
});

it('menerapkan diskon persen seperti kasir online', function () {
    $this->actingAs($this->cashier)
        ->postJson(route('pos.offline-transactions.store'), syncPayload($this->product, $this->cash, ['discount_percentage' => 10]))
        ->assertCreated();

    $transaction = PosTransaction::sole();

    expect((float) $transaction->discount_amount)->toBe(3000.0)
        ->and((float) $transaction->total_amount)->toBe(27000.0)
        ->and((float) $transaction->change_amount)->toBe(23000.0);
});

it('menolak transaksi yang tidak sah', function (string $case) {
    $other = syncCooperative('koperasi-lain');
    $otherProduct = syncProduct($other, syncStore($other), 5, 'Milik Lain');
    $gateway = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Gateway',
        'type' => 'bank_transfer',
        'payment_mode' => 'automatic',
        'is_active' => true,
    ]);

    $payload = match ($case) {
        'uang kurang' => syncPayload($this->product, $this->cash, ['cash_received' => 1000]),
        'produk koperasi lain' => syncPayload($otherProduct, $this->cash),
        'metode otomatis' => syncPayload($this->product, $gateway),
    };

    $this->actingAs($this->cashier)
        ->postJson(route('pos.offline-transactions.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonStructure(['message']);

    expect(PosTransaction::count())->toBe(0)
        ->and($this->product->fresh()->stock_quantity)->toBe(10);
})->with(['uang kurang', 'produk koperasi lain', 'metode otomatis']);

it('menerima metode manual non-tunai dengan bayar pas tanpa kembalian', function () {
    $transfer = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer Manual',
        'type' => 'bank_transfer',
        'payment_mode' => 'manual',
        'is_active' => true,
    ]);

    $this->actingAs($this->cashier)
        ->postJson(route('pos.offline-transactions.store'), syncPayload($this->product, $transfer, ['cash_received' => 0]))
        ->assertCreated();

    $transaction = PosTransaction::query()->firstOrFail();

    expect($transaction->payment_method_id)->toBe($transfer->id)
        ->and((float) $transaction->cash_received)->toBe(30000.0)
        ->and((float) $transaction->change_amount)->toBe(0.0);
});

it('memvalidasi bentuk permintaan', function () {
    $this->actingAs($this->cashier)
        ->postJson(route('pos.offline-transactions.store'), ['uuid' => 'bukan-uuid', 'items' => []])
        ->assertJsonValidationErrors(['uuid', 'created_at', 'payment_method_id', 'cash_received', 'items']);
});

it('menolak tamu dan pengguna tanpa izin kasir', function () {
    $payload = syncPayload($this->product, $this->cash);

    $this->postJson(route('pos.offline-transactions.store'), $payload)->assertUnauthorized();

    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]))
        ->postJson(route('pos.offline-transactions.store'), $payload)
        ->assertForbidden();

    expect(PosTransaction::count())->toBe(0);
});

it('memakai harga anggota dan mengaitkan anggota pada transaksi offline', function () {
    $member = Member::create(['cooperative_id' => $this->cooperative->id, 'full_name' => 'Siti Anggota', 'member_number' => 'M-001', 'membership_status' => 'active']);
    $this->product->update(['member_selling_price' => 14000]);

    $this->actingAs($this->cashier)
        ->postJson(route('pos.offline-transactions.store'), syncPayload($this->product, $this->cash, [
            'member_id' => $member->id,
            'items' => [['product_id' => $this->product->id, 'product_unit_id' => null, 'quantity' => 2, 'unit_price' => 14000]],
        ]))
        ->assertCreated();

    $transaction = PosTransaction::query()->firstOrFail();

    expect($transaction->member_id)->toBe($member->id)
        ->and($transaction->customer_name)->toBe('Siti Anggota')
        // Tanpa bagan akun, catatan jurnal tetap muncul; yang penting tidak ada catatan selisih harga.
        ->and((string) $transaction->review_note)->not->toContain('harga master');
});

it('menerima transaksi anggota yang sudah nonaktif sebagai pembeli umum dengan catatan tinjauan', function () {
    $member = Member::create(['cooperative_id' => $this->cooperative->id, 'full_name' => 'Budi Keluar', 'member_number' => 'M-002', 'membership_status' => 'resigned']);

    $this->actingAs($this->cashier)
        ->postJson(route('pos.offline-transactions.store'), syncPayload($this->product, $this->cash, ['member_id' => $member->id]))
        ->assertCreated();

    $transaction = PosTransaction::query()->firstOrFail();

    expect($transaction->member_id)->toBeNull()
        ->and($transaction->review_note)->toContain('tidak aktif');
});

it('memasukkan transaksi offline ke shift yang terbuka saat penjualan terjadi', function () {
    $shift = PosShift::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'cashier_id' => $this->cashier->id,
        'opened_at' => now()->subHours(3),
    ]);

    $this->actingAs($this->cashier)
        ->postJson(route('pos.offline-transactions.store'), syncPayload($this->product, $this->cash))
        ->assertCreated();

    $transaction = PosTransaction::sole();

    expect($transaction->pos_shift_id)->toBe($shift->id)
        ->and((string) $transaction->review_note)->not->toContain('shift');
});

it('memberi catatan bila transaksi offline terjadi di luar shift mana pun', function () {
    // Shift dibuka setelah penjualan offline (payload satu jam lalu), jadi tidak mencakupnya.
    PosShift::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'cashier_id' => $this->cashier->id,
        'opened_at' => now()->subMinutes(10),
    ]);

    $this->actingAs($this->cashier)
        ->postJson(route('pos.offline-transactions.store'), syncPayload($this->product, $this->cash))
        ->assertCreated();

    $transaction = PosTransaction::sole();

    expect($transaction->pos_shift_id)->toBeNull()
        ->and($transaction->review_note)->toContain('Tidak ada shift kasir');
});

it('memberi catatan bila transaksi offline terkirim setelah shift-nya ditutup', function () {
    $shift = PosShift::factory()->closed()->create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'cashier_id' => $this->cashier->id,
        'opened_at' => now()->subHours(3),
        'closed_at' => now()->subMinutes(5),
    ]);

    $this->actingAs($this->cashier)
        ->postJson(route('pos.offline-transactions.store'), syncPayload($this->product, $this->cash))
        ->assertCreated();

    $transaction = PosTransaction::sole();

    expect($transaction->pos_shift_id)->toBe($shift->id)
        ->and($transaction->review_note)->toContain('setelah shift ditutup');
});
