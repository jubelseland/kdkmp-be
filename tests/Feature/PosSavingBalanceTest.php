<?php

use App\Enums\CooperativeType;
use App\Enums\SavingBalanceScope;
use App\Exceptions\SavingOperationException;
use App\Filament\Pages\Pos as PosPage;
use App\Livewire\Pos;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Role;
use App\Models\SavingAccount;
use App\Models\SavingBalancePayment;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\Store;
use App\Models\User;
use App\Services\PosRefundService;
use App\Services\PosShiftService;
use App\Services\SavingTransactionSettlementService;
use App\Support\PermissionTeam;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    session()->flush();

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi POS Saldo',
        'slug' => 'koperasi-pos-saldo-'.uniqid(),
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko POS Saldo',
        'slug' => 'toko-pos-saldo-'.uniqid(),
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Permission::firstOrCreate(['name' => PosPage::SHIELD_PERMISSION, 'guard_name' => 'web']);
    $role = Role::findOrCreate('kasir-saldo', 'web');
    $role->givePermissionTo(PosPage::SHIELD_PERMISSION);
    PermissionTeam::syncUserRoles($this->user, [$role->id]);
    PermissionTeam::activate((int) $this->cooperative->id);
    $this->user->unsetRelation('roles');

    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Beras 1kg',
        'slug' => 'beras-1kg-'.uniqid(),
        'sku' => 'BRS-'.uniqid(),
        'unit' => 'pcs',
        'purchase_price' => 10000,
        'selling_price' => 15000,
        'stock_quantity' => 10,
        'is_active' => true,
    ]);

    ProductStockLayer::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'quantity_remaining' => 10,
        'unit_cost' => 10000,
        'opened_at' => now(),
    ]);

    $this->cash = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    $this->method = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Saldo Simpanan',
        'type' => PaymentMethod::TYPE_SAVING_BALANCE,
        'saving_balance_scope' => SavingBalanceScope::Voluntary,
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Anggota Kasir',
        'member_number' => 'M-KASIR-001',
        'membership_status' => 'active',
        'gender' => 'male',
        'phone' => '081234567890',
    ]);
    $this->member->forceFill(['payment_pin' => Hash::make('482915'), 'payment_pin_set_at' => now()])->save();

    $this->account = posSavingAccount('Simpanan Sukarela', 100000);

    openPosShift($this->user);
    $this->actingAs($this->user);
});

function posSavingAccount(string $typeName, float $balance): SavingAccount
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

/** Keranjang satu beras (Rp 15.000) dengan anggota dipilih dan metode saldo simpanan terpilih. */
function posSavingCart(bool $withMember = true): mixed
{
    $component = Livewire::test(Pos::class)->call('addToOrder', test()->product->id);

    if ($withMember) {
        $component->set('member_id', test()->member->id);
    }

    return $component->set('payment_method_id', test()->method->id);
}

it('menampilkan metode saldo simpanan hanya untuk anggota yang punya rekening yang bisa dipakai', function () {
    $component = Livewire::test(Pos::class)->call('addToOrder', $this->product->id);

    expect(collect($component->instance()->visiblePaymentMethods())->pluck('name')->all())->toBe(['Tunai']);

    $component->set('member_id', $this->member->id);

    expect(collect($component->instance()->visiblePaymentMethods())->pluck('name')->all())->toContain('Saldo Simpanan');

    $this->account->update(['balance' => 0]);
    $component->set('member_id', null)->set('member_id', $this->member->id);

    // Saldo nol masih "bisa dipakai" sebagai rekening; yang disembunyikan adalah anggota tanpa rekening sama sekali.
    $this->account->delete();
    $component->set('member_id', null)->set('member_id', $this->member->id);

    expect(collect($component->instance()->visiblePaymentMethods())->pluck('name')->all())->toBe(['Tunai']);
});

it('tidak menampilkan metode di kasir bila dibatasi untuk marketplace saja', function () {
    $this->method->update(['allowed_transaction_types' => ['marketplace']]);

    $component = Livewire::test(Pos::class)->call('addToOrder', $this->product->id)->set('member_id', $this->member->id);

    expect(collect($component->instance()->visiblePaymentMethods())->pluck('name')->all())->toBe(['Tunai']);
});

it('membayar transaksi POS dengan saldo simpanan dan PIN anggota', function () {
    foreach ([['1101', 'Kas', 'asset', 'debit'], ['1111', 'Persediaan', 'asset', 'debit'], ['2101', 'Simpanan Sukarela Anggota', 'liability', 'credit'], ['4101', 'Penjualan', 'revenue', 'credit'], ['5101', 'HPP', 'expense', 'debit']] as [$code, $name, $type, $normal]) {
        ChartOfAccount::create(['cooperative_id' => null, 'code' => $code, 'name' => $name, 'account_type' => $type, 'category' => $name, 'normal_balance' => $normal, 'is_active' => true]);
    }

    posSavingCart()
        ->call('checkout', null, '482915')
        ->assertHasNoErrors()
        ->assertNotNotified('Checkout gagal');

    $transaction = PosTransaction::sole();
    $payment = SavingBalancePayment::sole();

    expect($transaction->status)->toBe('completed')
        ->and($transaction->member_id)->toBe($this->member->id)
        ->and((float) $transaction->total_amount)->toBe(15000.0)
        ->and((float) $transaction->cash_received)->toBe(15000.0)
        ->and((float) $transaction->change_amount)->toBe(0.0)
        ->and((float) $this->account->fresh()->balance)->toBe(85000.0)
        ->and($payment->payable_id)->toBe($transaction->id)
        ->and((float) $payment->amount)->toBe(15000.0)
        ->and($this->product->fresh()->stock_quantity)->toBe(9)
        ->and($this->member->fresh()->payment_pin_failed_attempts)->toBe(0);

    // Jurnal mendebit simpanan sukarela, bukan kas.
    $journal = JournalEntry::query()->where('reference_type', PosTransaction::class)->where('reference_id', $transaction->id)->firstOrFail();
    $debitCodes = $journal->details()->where('debit_amount', '>', 0)->with('chartOfAccount')->get()->pluck('chartOfAccount.code')->all();
    expect($debitCodes)->toContain('2101')->not->toContain('1101');
});

it('menolak PIN kosong, bukan 6 angka, atau salah tanpa menyimpan transaksi', function () {
    $component = posSavingCart();

    $component->call('checkout', null, null)->assertHasErrors('payment_pin');
    $component->call('checkout', null, '12ab')->assertHasErrors('payment_pin');
    $component->call('checkout', null, '000111')->assertHasErrors('payment_pin');

    expect(PosTransaction::count())->toBe(0)
        ->and((float) $this->account->fresh()->balance)->toBe(100000.0)
        ->and($this->member->fresh()->payment_pin_failed_attempts)->toBe(1);
});

it('mengunci PIN setelah 5 kali salah di kasir', function () {
    $this->member->forceFill(['payment_pin_failed_attempts' => 4])->save();
    $component = posSavingCart();

    $component->call('checkout', null, '000111')->assertHasErrors('payment_pin');
    $component->call('checkout', null, '482915')->assertHasErrors('payment_pin');

    expect(PosTransaction::count())->toBe(0)
        ->and($this->member->fresh()->payment_pin_locked_until)->not->toBeNull();
});

it('menolak saldo tidak cukup tanpa memakai percobaan PIN', function () {
    $this->account->update(['balance' => 10000]);

    posSavingCart()
        ->call('checkout', null, '000111')
        ->assertHasErrors('saving_account_id');

    expect(PosTransaction::count())->toBe(0)
        ->and($this->member->fresh()->payment_pin_failed_attempts)->toBe(0);
});

it('meminta rekening dipilih bila lebih dari satu rekening cukup, lalu memotong rekening pilihan', function () {
    $second = posSavingAccount('Simpanan Sukarela Cadangan', 50000);

    $component = posSavingCart();

    $component->call('checkout', null, '482915')->assertHasErrors('saving_account_id');
    expect(PosTransaction::count())->toBe(0);

    $component->set('saving_account_id', $second->id)->call('checkout', null, '482915')->assertHasNoErrors();

    expect((float) $second->fresh()->balance)->toBe(35000.0)
        ->and((float) $this->account->fresh()->balance)->toBe(100000.0);
});

it('mengembalikan pilihan ke tunai bila pembeli umum memilih saldo simpanan', function () {
    $component = posSavingCart(withMember: false)
        ->assertSet('payment_method_id', $this->cash->id)
        ->assertSet('is_saving_balance', false);

    // Walau checkout dipanggil, tidak ada pemotongan saldo atau transaksi saldo simpanan.
    $component->call('checkout', null, '482915');

    expect(SavingBalancePayment::count())->toBe(0)
        ->and((float) $this->account->fresh()->balance)->toBe(100000.0);
});

it('mengembalikan pilihan ke tunai bila anggota diganti menjadi pembeli umum', function () {
    $component = posSavingCart()->assertSet('is_saving_balance', true);

    $component->set('member_id', null)
        ->assertSet('payment_method_id', $this->cash->id)
        ->assertSet('is_saving_balance', false);
});

it('mengembalikan saldo simpanan saat transaksi POS diretur, sekali saja', function () {
    posSavingCart()->call('checkout', null, '482915');
    $transaction = PosTransaction::sole();

    expect((float) $this->account->fresh()->balance)->toBe(85000.0);

    app(PosRefundService::class)->refund($transaction, $this->user, 'Barang rusak');

    expect((float) $this->account->fresh()->balance)->toBe(100000.0)
        ->and(SavingBalancePayment::sole()->isRefunded())->toBeTrue()
        ->and(app(PosRefundService::class)->needsRefundSource($transaction->fresh()))->toBeFalse();

    // Observer dipicu lagi tanpa efek.
    $transaction->fresh()->update(['notes' => 'catatan']);

    expect((float) $this->account->fresh()->balance)->toBe(100000.0);
});

it('tidak menghitung penjualan saldo simpanan sebagai uang di laci kasir', function () {
    posSavingCart()->call('checkout', null, '482915');

    $summary = app(PosShiftService::class)->summarize(PosShift::query()->latest('id')->firstOrFail());

    expect($summary['cash_sales'])->toBe(0.0)
        ->and($summary['non_cash_sales'])->toBe(15000.0)
        ->and($summary['expected_cash'])->toBe(0.0);
});

it('menampilkan kolom PIN di modal pembayaran, atau peringatan bila anggota belum punya PIN', function () {
    posSavingCart()
        ->call('openCheckoutModal')
        ->assertSee('PIN pembayaran anggota')
        ->assertSee('Serahkan perangkat kepada anggota');

    $this->member->forceFill(['payment_pin' => null])->save();

    posSavingCart()
        ->call('openCheckoutModal')
        ->assertSee('belum mengatur PIN pembayaran')
        ->assertDontSee('Serahkan perangkat kepada anggota');
});

it('memotong ulang saldo saat transaksi POS yang diretur diaktifkan kembali', function () {
    posSavingCart()->call('checkout', null, '482915');
    $transaction = PosTransaction::sole();

    app(PosRefundService::class)->refund($transaction, $this->user, 'Salah input');
    expect((float) $this->account->fresh()->balance)->toBe(100000.0);

    $transaction->fresh()->update(['status' => 'completed']);

    $payment = SavingBalancePayment::sole();
    expect((float) $this->account->fresh()->balance)->toBe(85000.0)
        ->and($payment->isRefunded())->toBeFalse()
        ->and($payment->refund_saving_transaction_id)->toBeNull();

    // Retur kedua tetap mengembalikan saldo satu kali.
    app(PosRefundService::class)->refund($transaction->fresh(), $this->user, 'Retur lagi');
    expect((float) $this->account->fresh()->balance)->toBe(100000.0);
});

it('menolak mengaktifkan kembali transaksi POS bila saldo anggota sudah tidak cukup', function () {
    posSavingCart()->call('checkout', null, '482915');
    $transaction = PosTransaction::sole();
    app(PosRefundService::class)->refund($transaction, $this->user, 'Salah input');

    $this->account->update(['balance' => 5000]);

    expect(fn () => $transaction->fresh()->update(['status' => 'completed']))
        ->toThrow(SavingOperationException::class, 'Tidak bisa diaktifkan kembali');

    expect($transaction->fresh()->status)->toBe('refunded')
        ->and((float) $this->account->fresh()->balance)->toBe(5000.0);
});

it('memotong ulang saldo saat transaksi POS yang dihapus dipulihkan, dan menolaknya bila saldo kurang', function () {
    posSavingCart()->call('checkout', null, '482915');
    $transaction = PosTransaction::sole();

    $transaction->delete();
    expect((float) $this->account->fresh()->balance)->toBe(100000.0);

    $this->account->update(['balance' => 5000]);
    $deleted = PosTransaction::withTrashed()->findOrFail($transaction->id);
    expect(fn () => $deleted->restore())->toThrow(SavingOperationException::class);
    expect(PosTransaction::withTrashed()->findOrFail($transaction->id)->trashed())->toBeTrue();

    $this->account->update(['balance' => 100000]);
    PosTransaction::withTrashed()->findOrFail($transaction->id)->restore();

    expect((float) $this->account->fresh()->balance)->toBe(85000.0)
        ->and(SavingBalancePayment::sole()->isRefunded())->toBeFalse();
});

it('menolak membatalkan potongan belanja dari menu transaksi simpanan; saldo hanya kembali lewat retur', function () {
    posSavingCart()->call('checkout', null, '482915');
    $transaction = PosTransaction::sole();
    $deduction = SavingTransaction::latest('id')->firstOrFail();

    expect(fn () => app(SavingTransactionSettlementService::class)->cancelLastConfirmed($deduction, 'Salah input'))
        ->toThrow(RuntimeException::class, 'retur belanjanya')
        ->and((float) $this->account->fresh()->balance)->toBe(85000.0);

    app(PosRefundService::class)->refund($transaction, $this->user, 'Rusak');
    expect((float) $this->account->fresh()->balance)->toBe(100000.0);
});
