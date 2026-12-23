<?php

use App\Enums\CooperativeType;
use App\Enums\SavingBalanceScope;
use App\Exceptions\SavingOperationException;
use App\Models\Cart;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\Member;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\SavingAccount;
use App\Models\SavingBalancePayment;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\Store;
use App\Models\User;
use App\Services\OrderLifecycleService;
use App\Services\SavingBalancePaymentService;
use App\Support\InternalMarkers;
use App\Support\MemberNumberGenerator;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-cosaldo-'.uniqid(),
        'name' => 'Koperasi Checkout Saldo',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Saldo',
        'member_number' => MemberNumberGenerator::generate($this->cooperative->id),
        'nik' => '3201000000000009',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);
    $this->member->forceFill(['payment_pin' => Hash::make('482915'), 'payment_pin_set_at' => now()])->save();

    $makeStore = function (string $name, int $price): Product {
        $store = Store::create([
            'cooperative_id' => $this->cooperative->id,
            'name' => $name,
            'slug' => str($name)->slug().'-'.uniqid(),
            'store_type' => 'general',
            'is_active' => true,
            'latitude' => -6.2,
            'longitude' => 106.8,
        ]);

        $product = Product::create([
            'cooperative_id' => $this->cooperative->id,
            'store_id' => $store->id,
            'name' => 'Produk '.$name,
            'slug' => 'produk-'.uniqid(),
            'sku' => 'SKU-'.uniqid(),
            'unit' => 'pcs',
            'type' => 'general',
            'weight' => 1,
            'purchase_price' => 1000,
            'selling_price' => $price,
            'stock_quantity' => 20,
            'is_active' => true,
        ]);

        ProductStockLayer::create([
            'product_id' => $product->id,
            'cooperative_id' => $this->cooperative->id,
            'quantity_remaining' => 20,
            'unit_cost' => 1000,
            'opened_at' => now(),
        ]);

        return $product;
    };

    $this->rice = $makeStore('Toko Beras', 65000);
    $this->soap = $makeStore('Toko Sabun', 10000);

    // Total belanja: 2 x 65.000 + 1 x 10.000 = Rp 140.000, dua toko = dua pesanan.
    foreach ([[$this->rice, 2], [$this->soap, 1]] as [$product, $quantity]) {
        $this->actingAs($this->user)
            ->postJson('/api/cart', ['product_id' => $product->id, 'quantity' => $quantity])
            ->assertCreated();
    }

    $this->method = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Saldo Simpanan',
        'type' => PaymentMethod::TYPE_SAVING_BALANCE,
        'saving_balance_scope' => SavingBalanceScope::Voluntary,
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $this->account = saldoAccount('Simpanan Sukarela', 200000);

    $this->checkout = fn (array $extra = []) => $this->actingAs($this->user)->postJson('/api/orders/checkout', [
        'delivery_type' => 'pickup',
        'payment_method_id' => $this->method->id,
        'payment_pin' => '482915',
        ...$extra,
    ]);
});

function saldoAccount(string $typeName, float $balance): SavingAccount
{
    $type = SavingType::create([
        'cooperative_id' => test()->cooperative->id,
        'name' => $typeName,
        'code' => strtoupper(str_replace(' ', '-', $typeName)).'-'.uniqid(),
        'minimum_amount' => 0,
        'is_mandatory' => false,
        'is_withdrawable' => true,
        'is_active' => true,
    ]);

    return SavingAccount::create([
        'cooperative_id' => test()->cooperative->id,
        'member_id' => test()->member->id,
        'saving_type_id' => $type->id,
        'account_number' => 'ACC-'.uniqid(),
        'balance' => $balance,
        'total_deposits' => $balance,
        'total_withdrawals' => 0,
    ]);
}

it('membayar seluruh pesanan checkout dengan PIN dan saldo simpanan', function () {
    ($this->checkout)()
        ->assertCreated()
        ->assertJsonPath('message', 'Pesanan berhasil dibayar dengan saldo simpanan')
        ->assertJsonPath('data.total_payable', 140000)
        ->assertJsonCount(2, 'data.orders');

    $orders = Order::query()->where('member_id', $this->member->id)->get();

    expect($orders)->toHaveCount(2)
        ->and($orders->pluck('status')->unique()->all())->toBe(['confirmed'])
        ->and((float) $this->account->fresh()->balance)->toBe(60000.0)
        ->and(SavingBalancePayment::count())->toBe(2)
        ->and((float) SavingBalancePayment::sum('amount'))->toBe(140000.0)
        ->and($this->rice->fresh()->stock_quantity)->toBe(18)
        ->and($this->member->fresh()->payment_pin_failed_attempts)->toBe(0);

    // Keranjang sudah dikosongkan.
    $this->actingAs($this->user)->getJson('/api/cart')->assertSuccessful();
    expect(Cart::query()->where('user_id', $this->user->id)->count())->toBe(0);
});

it('menolak checkout saldo simpanan tanpa PIN, belum punya PIN, atau PIN salah', function () {
    ($this->checkout)(['payment_pin' => null])
        ->assertUnprocessable()->assertJsonPath('code', 'payment_pin.required');

    ($this->checkout)(['payment_pin' => '000111'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'payment_pin.invalid')
        ->assertJsonPath('errors.remaining_attempts', 4);

    // Percobaan salah tetap tercatat walau checkout gagal.
    expect($this->member->fresh()->payment_pin_failed_attempts)->toBe(1)
        ->and(Order::count())->toBe(0)
        ->and((float) $this->account->fresh()->balance)->toBe(200000.0);

    $this->member->forceFill(['payment_pin' => null])->save();

    ($this->checkout)()
        ->assertUnprocessable()->assertJsonPath('code', 'payment_pin.not_set');
});

it('mengunci PIN pada percobaan salah ke-5 di checkout', function () {
    // Throttle checkout membatasi jumlah permintaan per menit, jadi empat kegagalan sebelumnya disiapkan langsung.
    $this->member->forceFill(['payment_pin_failed_attempts' => 4])->save();

    ($this->checkout)(['payment_pin' => '000111'])
        ->assertStatus(423)->assertJsonPath('code', 'payment_pin.locked');

    // PIN yang benar pun ditolak selama terkunci.
    ($this->checkout)()
        ->assertStatus(423)->assertJsonPath('code', 'payment_pin.locked');

    expect(Order::count())->toBe(0);
});

it('menolak dan membatalkan seluruh checkout bila saldo tidak cukup', function () {
    $this->account->update(['balance' => 100000]);

    ($this->checkout)()
        ->assertUnprocessable()->assertJsonPath('code', 'saving_balance.insufficient');

    expect(Order::count())->toBe(0)
        ->and(SavingBalancePayment::count())->toBe(0)
        ->and((float) $this->account->fresh()->balance)->toBe(100000.0)
        ->and($this->rice->fresh()->stock_quantity)->toBe(20)
        ->and(Cart::query()->where('user_id', $this->user->id)->count())->toBe(2);
});

it('meminta rekening dipilih bila lebih dari satu rekening bisa menutup total', function () {
    $second = saldoAccount('Simpanan Sukarela Cadangan', 300000);

    ($this->checkout)()
        ->assertUnprocessable()->assertJsonPath('code', 'saving_balance.account_required');

    ($this->checkout)(['saving_account_id' => $second->id])->assertCreated();

    expect((float) $second->fresh()->balance)->toBe(160000.0)
        ->and((float) $this->account->fresh()->balance)->toBe(200000.0);
});

it('menolak rekening yang tidak bisa dipakai', function () {
    $mandatory = saldoAccount('Simpanan Wajib', 500000);
    $mandatory->savingType->update(['is_mandatory' => true]);

    ($this->checkout)(['saving_account_id' => $mandatory->id])
        ->assertUnprocessable()->assertJsonPath('code', 'saving_balance.account_not_allowed');

    expect(Order::count())->toBe(0);
});

it('hanya untuk anggota aktif', function () {
    Member::query()->whereKey($this->member->id)->update(['membership_status' => 'pending']);
    $this->user->unsetRelation('member');

    ($this->checkout)()
        ->assertUnprocessable()->assertJsonPath('code', 'order.saving_balance_member_only');
});

it('menghormati batasan jenis transaksi metode', function () {
    $this->method->update(['allowed_transaction_types' => ['pos']]);

    ($this->checkout)()
        ->assertNotFound()->assertJsonPath('code', 'order.payment_method_not_found');
});

it('mengembalikan saldo saat pesanan ditolak admin, sekali saja per pesanan', function () {
    ($this->checkout)()->assertCreated();

    $order = Order::query()->where('member_id', $this->member->id)->orderBy('id')->first();

    app(OrderLifecycleService::class)->rejectByAdmin($order, 'Stok bermasalah', $this->user->id);

    $payment = SavingBalancePayment::query()->where('payable_id', $order->id)->firstOrFail();

    expect($payment->isRefunded())->toBeTrue()
        ->and((float) $this->account->fresh()->balance)->toBe(60000.0 + (float) $payment->amount)
        ->and(SavingBalancePayment::query()->whereNotNull('refunded_at')->count())->toBe(1);

    // Pembatalan ulang lewat jalur lain tidak mengembalikan dua kali.
    expect(app(SavingBalancePaymentService::class)->refund($order, 'Ulang'))->toBeNull();

    $balance = (float) $this->account->fresh()->balance;
    $order->refresh()->update(['cancellation_reason' => 'Catatan']);
    expect((float) $this->account->fresh()->balance)->toBe($balance);
});

it('menjurnal penjualan dengan mendebit simpanan sukarela, bukan kas', function () {
    foreach ([['1101', 'Kas', 'asset', 'debit'], ['1111', 'Persediaan', 'asset', 'debit'], ['2101', 'Simpanan Sukarela Anggota', 'liability', 'credit'], ['4101', 'Penjualan', 'revenue', 'credit'], ['5101', 'HPP', 'expense', 'debit']] as [$code, $name, $type, $normal]) {
        ChartOfAccount::create([
            'cooperative_id' => null,
            'code' => $code,
            'name' => $name,
            'account_type' => $type,
            'category' => $name,
            'normal_balance' => $normal,
            'is_active' => true,
        ]);
    }

    ($this->checkout)()->assertCreated();

    $order = Order::query()->where('member_id', $this->member->id)->where('total_amount', 10000)->firstOrFail();
    $order->update(['status' => 'completed', 'completed_date' => now()->toDateString()]);

    $journal = JournalEntry::query()->where('reference_type', Order::class)->where('reference_id', $order->id)->firstOrFail();
    $debitCodes = $journal->details()->where('debit_amount', '>', 0)->with('chartOfAccount')->get()->pluck('chartOfAccount.code')->all();

    expect($debitCodes)->toContain('2101')->not->toContain('1101');
});

it('memotong ulang saldo saat pesanan yang dihapus dipulihkan', function () {
    ($this->checkout)()->assertCreated();

    $order = Order::query()->where('member_id', $this->member->id)->where('total_amount', 10000)->firstOrFail();
    $before = (float) $this->account->fresh()->balance;

    $order->delete();
    expect((float) $this->account->fresh()->balance)->toBe($before + 10000.0);

    Order::withTrashed()->findOrFail($order->id)->restore();

    expect((float) $this->account->fresh()->balance)->toBe($before);
});

it('menolak memulihkan pesanan yang dihapus bila saldo anggota sudah tidak cukup', function () {
    ($this->checkout)()->assertCreated();

    $order = Order::query()->where('member_id', $this->member->id)->where('total_amount', 10000)->firstOrFail();
    $order->delete();

    $this->account->update(['balance' => 5000]);

    expect(fn () => Order::withTrashed()->findOrFail($order->id)->restore())
        ->toThrow(SavingOperationException::class, 'tidak cukup');

    expect(Order::withTrashed()->findOrFail($order->id)->trashed())->toBeTrue()
        ->and((float) $this->account->fresh()->balance)->toBe(5000.0);
});

it('tidak mengirim penanda teknis jurnal ke client di riwayat simpanan dan laporan', function () {
    ($this->checkout)()->assertCreated();

    $order = Order::query()->where('member_id', $this->member->id)->where('total_amount', 10000)->firstOrFail();
    app(OrderLifecycleService::class)->rejectByAdmin($order, 'Uji', $this->user->id);

    $stored = SavingTransaction::query()->where('saving_account_id', $this->account->id)->pluck('description');
    expect($stored->filter(fn ($text) => str_contains($text, SavingBalancePaymentService::PAYMENT_MARKER)))->not->toBeEmpty();

    $list = $this->actingAs($this->user)->getJson('/api/v1/savings/transactions?per_page=50')->assertSuccessful();
    $descriptions = collect($list->json('data.transactions'))->pluck('description');
    expect($descriptions->filter(fn ($text) => str_contains((string) $text, 'Pembayaran pesanan')))->not->toBeEmpty()
        ->and($descriptions->filter(fn ($text) => str_contains((string) $text, '[')))->toBeEmpty();

    $id = collect($list->json('data.transactions'))->firstWhere(fn ($row) => str_contains((string) $row['description'], 'Pembayaran pesanan'))['id'];
    expect($this->actingAs($this->user)->getJson("/api/v1/savings/transactions/{$id}")->assertSuccessful()->json('data.description'))->not->toContain('[');

    $report = $this->actingAs($this->user)->getJson('/api/v1/reports/transactions?per_page=50')->assertSuccessful();
    expect($report->getContent())->toContain('Pembayaran pesanan')->not->toContain('SAVING_BALANCE_PAYMENT');
});

it('membuang semua penanda teknis dari teks', function () {
    expect(InternalMarkers::strip('Potong simpanan [MEMBER_CREDIT_OFFSET]'))->toBe('Potong simpanan')
        ->and(InternalMarkers::strip('Pencairan SHU [SHU_PAYOUT]'))->toBe('Pencairan SHU')
        ->and(InternalMarkers::strip('Bayar [SAVING_BALANCE_PAYMENT] lagi'))->toBe('Bayar lagi')
        ->and(InternalMarkers::strip('Setoran biasa'))->toBe('Setoran biasa')
        ->and(InternalMarkers::strip(null))->toBeNull();
});
