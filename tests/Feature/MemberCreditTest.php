<?php

use App\Enums\CooperativeType;
use App\Enums\PaymentMode;
use App\Exceptions\MemberResignationOperationException;
use App\Filament\Pages\Pos as PosPage;
use App\Livewire\Pos;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\JournalFailure;
use App\Models\Member;
use App\Models\MemberReceivable;
use App\Models\MemberReceivablePayment;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Policies\MemberReceivablePolicy;
use App\Services\JournalFailureService;
use App\Services\MemberCreditService;
use App\Services\MemberResignationService;
use App\Services\PosOfflineCatalogBuilder;
use App\Services\PosOfflineSyncService;
use App\Services\PosRefundService;
use App\Services\PosShiftService;
use App\Support\PermissionTeam;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * Kriteria terima fase 1 belanja kredit anggota.
 * Contoh memakai anggota dengan limit Rp500.000 dan piutang awal Rp0.
 */
beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    session()->flush();

    foreach ([
        ['1101', 'Kas', 'asset', 'debit'],
        ['1102', 'Bank', 'asset', 'debit'],
        ['1103', 'Piutang Usaha Gerai', 'asset', 'debit'],
        ['1111', 'Persediaan Gerai', 'asset', 'debit'],
        ['4101', 'Penjualan pada Anggota', 'revenue', 'credit'],
        ['4102', 'Penjualan non Anggota', 'revenue', 'credit'],
        ['5101', 'Harga Pokok Penjualan', 'expense', 'debit'],
        ['5299', 'Beban Piutang Tak Tertagih', 'expense', 'debit'],
    ] as [$code, $name, $type, $normal]) {
        ChartOfAccount::create([
            'cooperative_id' => null,
            'code' => $code,
            'name' => $name,
            'account_type' => $type,
            'category' => 'Test',
            'normal_balance' => $normal,
            'cash_flow_category' => 'operating',
            'level' => 1,
            'order' => 1,
            'is_active' => true,
        ]);
    }

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Kredit',
        'slug' => 'koperasi-kredit',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Gerai Kredit',
        'slug' => 'gerai-kredit',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    $role = Role::findOrCreate('kasir-kredit', 'web');
    foreach ([PosPage::SHIELD_PERMISSION, MemberCreditService::PERMISSION_SELL, MemberCreditService::PERMISSION_RECEIVE_PAYMENT] as $name) {
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        $role->givePermissionTo($name);
    }
    foreach ([MemberCreditService::PERMISSION_APPROVE_OVER_LIMIT, MemberCreditService::PERMISSION_CANCEL_PAYMENT, MemberCreditService::PERMISSION_WRITE_OFF, MemberCreditService::PERMISSION_VIEW_REPORT] as $name) {
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }
    PermissionTeam::syncUserRoles($this->user, [$role->id]);
    PermissionTeam::activate((int) $this->cooperative->id);
    $this->user->unsetRelation('roles');

    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'name' => 'Beras 5kg',
        'slug' => 'beras-5kg',
        'sku' => 'BRS5',
        'unit' => 'pcs',
        'purchase_price' => 40000,
        'selling_price' => 50000,
        'stock_quantity' => 50,
        'is_active' => true,
    ]);
    ProductStockLayer::create([
        'product_id' => $this->product->id,
        'cooperative_id' => $this->cooperative->id,
        'quantity_remaining' => 50,
        'unit_cost' => 40000,
        'opened_at' => now(),
    ]);
    $this->product->ensureDefaultUnit();

    $this->cash = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);
    $this->credit = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Kredit anggota',
        'type' => PaymentMethod::TYPE_MEMBER_CREDIT,
        'is_active' => true,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Siti Anggota',
        'member_number' => 'A-001',
        'membership_status' => 'active',
        'phone' => '081200000001',
    ]);

    $this->service = app(MemberCreditService::class);
    $this->service->setLimit($this->member, 500_000, $this->user, 'Limit awal');

    $this->shift = openPosShift($this->user);
    $this->actingAs($this->user);
});

/** Belanja kredit lewat layar kasir: qty barang @Rp50.000. */
function creditCheckout(int $qty, ?string $overrideReason = null)
{
    $component = Livewire::test(Pos::class)
        ->set('member_id', test()->member->id)
        ->call('addToOrder', test()->product->id);

    if ($qty > 1) {
        $component->call('syncLineQuantity', 0, $qty);
    }

    return $component
        ->set('payment_method_id', test()->credit->id)
        ->set('credit_override_reason', $overrideReason ?? '')
        ->call('checkout');
}

function expectedCash(): float
{
    return app(PosShiftService::class)->summarize(test()->shift->refresh())['expected_cash'];
}

it('belanja Rp200.000 secara kredit: piutang Rp200.000, sisa limit Rp300.000, kas shift tidak berubah', function () {
    creditCheckout(4)->assertHasNoErrors()->assertSet('showConfirmationModal', true);

    $transaction = PosTransaction::sole();
    $receivable = MemberReceivable::sole();

    expect((float) $transaction->total_amount)->toBe(200000.0)
        ->and((float) $transaction->cash_received)->toBe(0.0)
        ->and((float) $receivable->outstanding_amount)->toBe(200000.0)
        ->and($receivable->due_date->toDateString())->toBe($this->service->dueDateFor(now())->toDateString())
        ->and($this->service->summary($this->member->refresh())['available'])->toBe(300000.0)
        ->and(expectedCash())->toBe(0.0);

    $summary = app(PosShiftService::class)->summarize($this->shift);
    expect($summary['credit_sales'])->toBe(200000.0)
        ->and($summary['non_cash_sales'])->toBe(0.0);
});

it('menetapkan jatuh tempo tagihan tanggal 20 bulan berikutnya', function (string $saleDate, string $dueDate) {
    $this->travelTo($saleDate.' 10:00:00');
    creditCheckout(1);

    expect(MemberReceivable::sole()->due_date->toDateString())->toBe($dueDate)
        ->and($this->service->summary($this->member->refresh())['next_due_date'])->toBe($dueDate);
})->with([
    'awal bulan' => ['2026-11-01', '2026-12-20'],
    'tepat tanggal 20' => ['2026-11-20', '2026-12-20'],
    'akhir tahun' => ['2026-12-31', '2027-01-20'],
    'akhir Januari' => ['2027-01-31', '2027-02-20'],
]);

it('menolak belanja Rp350.000 berikutnya karena melewati sisa limit', function () {
    creditCheckout(4);
    creditCheckout(7)->assertSet('showConfirmationModal', false);

    expect(PosTransaction::count())->toBe(1)
        ->and(MemberReceivable::count())->toBe(1)
        ->and($this->product->refresh()->stock_quantity)->toBe(46);
});

it('pengurus toko boleh menyetujui belanja melewati limit dengan alasan tercatat', function () {
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Role::findByName('kasir-kredit', 'web')->givePermissionTo(MemberCreditService::PERMISSION_APPROVE_OVER_LIMIT);
    PermissionTeam::activate((int) $this->cooperative->id);
    $this->user->unsetRelation('roles');
    app()['cache']->forget(config('permission.cache.key'));

    creditCheckout(11, 'Hajatan keluarga, disetujui Ketua')->assertSet('showConfirmationModal', true);

    $receivable = MemberReceivable::sole();
    expect((float) $receivable->amount)->toBe(550000.0)
        ->and($receivable->over_limit_approved_by)->toBe($this->user->id)
        ->and($receivable->over_limit_reason)->toBe('Hajatan keluarga, disetujui Ketua');
});

it('memeriksa limit terhadap piutang terkini di dalam kunci baris anggota', function () {
    // Dua kasir menjual bersamaan: penjualan kedua membaca piutang setelah penjualan pertama tersimpan,
    // karena baris anggota dikunci sampai transaksi pertama selesai.
    $make = fn (float $total) => PosTransaction::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'member_id' => $this->member->id,
        'payment_method_id' => $this->credit->id,
        'subtotal' => $total,
        'total_amount' => $total,
        'cash_received' => 0,
        'change_amount' => 0,
        'status' => 'completed',
        'transaction_date' => now(),
    ]);

    DB::transaction(fn () => $this->service->recordCreditSale($make(300000), $this->user));

    expect(fn () => DB::transaction(fn () => $this->service->recordCreditSale($make(300000), $this->user)))
        ->toThrow(RuntimeException::class, 'melewati sisa limit');

    expect(MemberReceivable::count())->toBe(1);
});

it('bayar tunai Rp50.000: piutang Rp150.000, kas shift bertambah Rp50.000', function () {
    creditCheckout(4);

    $this->service->receivePayment($this->member, 50000, MemberReceivablePayment::METHOD_CASH, $this->user, shift: $this->shift);

    expect($this->service->outstandingTotal($this->member->id))->toBe(150000.0)
        ->and(expectedCash())->toBe(50000.0);
});

it('menolak bayar melebihi sisa piutang', function () {
    creditCheckout(4);

    expect(fn () => $this->service->receivePayment($this->member, 200001, MemberReceivablePayment::METHOD_CASH, $this->user))
        ->toThrow(RuntimeException::class, 'melebihi sisa tagihan');

    expect(MemberReceivablePayment::count())->toBe(0);
});

it('mencatat pembayaran yang dikirim dua kali hanya sekali', function () {
    creditCheckout(4);

    $first = $this->service->receivePayment($this->member, 50000, MemberReceivablePayment::METHOD_CASH, $this->user, 'kunci-sama');
    $second = $this->service->receivePayment($this->member, 50000, MemberReceivablePayment::METHOD_CASH, $this->user, 'kunci-sama');

    expect($second->id)->toBe($first->id)
        ->and(MemberReceivablePayment::count())->toBe(1)
        ->and(JournalEntry::where('reference_type', MemberReceivablePayment::class)->count())->toBe(1)
        ->and($this->service->outstandingTotal($this->member->id))->toBe(150000.0);
});

it('melunasi tagihan tertua lebih dulu dan menunggu konfirmasi untuk transfer', function () {
    creditCheckout(2);
    creditCheckout(2);
    [$older, $newer] = MemberReceivable::orderBy('id')->get()->all();

    $transfer = $this->service->receivePayment($this->member, 120000, MemberReceivablePayment::METHOD_BANK_TRANSFER, $this->user, reference: 'TRF-1');
    expect($this->service->outstandingTotal($this->member->id))->toBe(200000.0);

    $this->service->confirmPayment($transfer, $this->user);

    expect($older->refresh()->status)->toBe(MemberReceivable::STATUS_PAID)
        ->and((float) $newer->refresh()->outstanding_amount)->toBe(80000.0)
        ->and(expectedCash())->toBe(0.0);
});

it('membatalkan pembayaran salah input: sisa tagihan kembali dan jejaknya tetap tersimpan', function () {
    creditCheckout(4);
    $payment = $this->service->receivePayment($this->member, 50000, MemberReceivablePayment::METHOD_CASH, $this->user, shift: $this->shift);

    $this->service->cancelPayment($payment, $this->user, 'Salah input');

    expect($this->service->outstandingTotal($this->member->id))->toBe(200000.0)
        ->and($payment->refresh()->status)->toBe(MemberReceivablePayment::STATUS_CANCELLED)
        ->and($payment->allocations()->count())->toBe(1)
        ->and(expectedCash())->toBe(0.0);
});

it('retur belanja yang belum dibayar mengembalikan piutang, stok, dan limit tanpa uang keluar', function () {
    creditCheckout(4);

    app(PosRefundService::class)->refund(PosTransaction::sole(), $this->user, 'Barang rusak');

    expect(MemberReceivable::sole()->status)->toBe(MemberReceivable::STATUS_CANCELLED)
        ->and($this->service->outstandingTotal($this->member->id))->toBe(0.0)
        ->and($this->service->summary($this->member->refresh())['available'])->toBe(500000.0)
        ->and($this->product->refresh()->stock_quantity)->toBe(50)
        ->and(MemberReceivablePayment::count())->toBe(0)
        ->and(expectedCash())->toBe(0.0);

    $reversal = JournalEntry::where('reference_type', PosTransaction::class)->where('notes', 'like', 'Pembalikan%')->sole();
    expect($reversal->journal_date->toDateString())->toBe(today()->toDateString());
});

it('retur setelah dibayar sebagian mengembalikan kelebihan bayar dari laci shift', function () {
    creditCheckout(4);
    $this->service->receivePayment($this->member, 50000, MemberReceivablePayment::METHOD_CASH, $this->user, shift: $this->shift);

    expect(app(PosRefundService::class)->needsRefundSource(PosTransaction::sole()->load('paymentMethod')))->toBeTrue();

    app(PosRefundService::class)->refund(PosTransaction::sole(), $this->user, 'Batal beli', $this->shift->id);

    $refund = MemberReceivablePayment::where('direction', MemberReceivablePayment::DIRECTION_REFUND)->sole();
    expect((float) $refund->amount)->toBe(50000.0)
        ->and($refund->pos_shift_id)->toBe($this->shift->id)
        ->and($this->service->outstandingTotal($this->member->id))->toBe(0.0)
        ->and(expectedCash())->toBe(0.0)
        ->and($this->service->ledger($this->member)->last()['balance'])->toBe(0.0);
});

it('menyembunyikan metode kredit untuk pembeli umum dan anggota nonaktif', function () {
    $creditVisible = fn ($component): bool => collect($component->instance()->visiblePaymentMethods())->contains('is_credit', true);

    expect($creditVisible(Livewire::test(Pos::class)))->toBeFalse();
    expect($creditVisible(Livewire::test(Pos::class)->set('member_id', $this->member->id)))->toBeTrue();

    $this->member->update(['membership_status' => 'inactive']);
    expect($creditVisible(Livewire::test(Pos::class)->set('member_id', $this->member->id)))->toBeFalse();

    // Pembeli umum tidak bisa memaksa metode kredit lewat request.
    Livewire::test(Pos::class)
        ->call('addToOrder', $this->product->id)
        ->set('payment_method_id', $this->credit->id)
        ->call('checkout');

    expect(PosTransaction::count())->toBe(0);
});

it('tidak menerima metode kredit di kasir offline', function () {
    $catalog = app(PosOfflineCatalogBuilder::class)->build($this->cooperative->id);
    expect(collect($catalog['payment_methods'])->pluck('id'))->not->toContain($this->credit->id);

    expect(fn () => app(PosOfflineSyncService::class)->store($this->user, [
        'uuid' => (string) Str::uuid(),
        'payment_method_id' => $this->credit->id,
        'member_id' => $this->member->id,
        'sold_at' => now()->toIso8601String(),
        'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price' => 50000]],
    ]))->toThrow(RuntimeException::class, 'tidak tersedia untuk kasir offline');

    expect(MemberReceivable::count())->toBe(0);
});

it('menahan pengunduran diri anggota yang masih berutang dengan pesan jelas', function () {
    creditCheckout(4);

    expect(fn () => app(MemberResignationService::class)->store($this->member, ['reason' => 'Pindah kota']))
        ->toThrow(MemberResignationOperationException::class, 'masih punya tagihan belanja kredit Rp 200.000');
});

it('membuat jurnal seimbang sesuai tabel dan total kartu piutang sama dengan saldo 1103', function () {
    creditCheckout(4);
    creditCheckout(2);
    $this->service->receivePayment($this->member, 50000, MemberReceivablePayment::METHOD_CASH, $this->user);
    $transfer = $this->service->receivePayment($this->member, 30000, MemberReceivablePayment::METHOD_BANK_TRANSFER, $this->user, reference: 'TRF-2');
    $this->service->confirmPayment($transfer, $this->user);
    app(PosRefundService::class)->refund(PosTransaction::orderByDesc('id')->first(), $this->user, 'Retur');

    $writeOffTarget = MemberReceivable::open()->sole();
    $this->service->writeOff($writeOffTarget, $this->user, 'Macet', 'SK-01/2026', ChartOfAccount::where('code', '5299')->value('id'));

    foreach (JournalEntry::with('details')->get() as $journal) {
        expect(round((float) $journal->details->sum('debit_amount'), 2))
            ->toBe(round((float) $journal->details->sum('credit_amount'), 2), $journal->description);
    }

    $accountId = fn (string $code) => ChartOfAccount::where('code', $code)->value('id');
    $sale = JournalEntry::where('reference_type', PosTransaction::class)->orderBy('id')->first();
    expect($sale->details->firstWhere('debit_amount', '>', 0)->chart_of_account_id)->toBe($accountId('1103'))
        ->and($sale->details->firstWhere('credit_amount', '>', 0)->chart_of_account_id)->toBe($accountId('4101'));

    $transferJournal = JournalEntry::where('reference_type', MemberReceivablePayment::class)->where('reference_id', $transfer->id)->sole();
    expect($transferJournal->details->firstWhere('debit_amount', '>', 0)->chart_of_account_id)->toBe($accountId('1102'));

    $balance1103 = (float) JournalEntryDetail::where('chart_of_account_id', $accountId('1103'))->sum(DB::raw('debit_amount - credit_amount'));
    $ledgerBalance = (float) Member::all()->sum(fn (Member $member) => $this->service->ledger($member)->last()['balance'] ?? 0);

    expect(round($balance1103, 2))->toBe(round($ledgerBalance, 2))
        ->and($ledgerBalance)->toBe(0.0);
});

it('pengguna koperasi lain tidak bisa melihat atau mengubah piutang', function () {
    creditCheckout(4);

    $other = Cooperative::create(['name' => 'Koperasi Lain', 'slug' => 'koperasi-lain', 'village_id' => 1, 'status' => 'active', 'type' => CooperativeType::Umum]);
    $outsider = User::factory()->create(['cooperative_id' => $other->id]);

    expect(app(MemberReceivablePolicy::class)->view($outsider, MemberReceivable::sole()))->toBeFalse();

    expect(fn () => $this->service->receivePayment($this->member, 1000, MemberReceivablePayment::METHOD_CASH, $outsider))
        ->toThrow(RuntimeException::class, 'bukan anggota koperasi Anda');
});

it('mencetak KREDIT, jatuh tempo, dan total piutang pada struk', function () {
    $component = creditCheckout(4)->call('printBluetooth');
    $event = collect($component->effects['dispatches'] ?? [])->firstWhere('name', 'doPrintReceipt');
    expect($event)->not->toBeNull()
        ->and((float) $event['params']['credit']['total_outstanding'])->toBe(200000.0)
        ->and($event['params']['credit']['due_date'])->toBe(app(MemberCreditService::class)->dueDateFor(now())->format('d-m-Y'));
});

describe('metode pembayaran di kasir', function () {
    beforeEach(function () {
        $this->va = PaymentMethod::create([
            'cooperative_id' => $this->cooperative->id,
            'name' => 'VA BTN',
            'type' => 'virtual_account',
            'payment_mode' => PaymentMode::Automatic,
            'is_active' => true,
        ]);
        $this->autoQris = PaymentMethod::create([
            'cooperative_id' => $this->cooperative->id,
            'name' => 'QRIS Otomatis',
            'type' => 'qris',
            'payment_mode' => PaymentMode::Automatic,
            'is_active' => true,
        ]);
        $this->manualQris = PaymentMethod::create([
            'cooperative_id' => $this->cooperative->id,
            'name' => 'QRIS Manual',
            'type' => 'qris',
            'payment_mode' => PaymentMode::Manual,
            'is_active' => true,
        ]);
    });

    it('#2 menyembunyikan metode VA dan bermode otomatis, tetap menampilkan tunai, manual, dan kredit anggota', function () {
        $ids = collect(Livewire::test(Pos::class)->get('payment_methods'))->pluck('id')->all();

        expect($ids)->toContain($this->cash->id, $this->credit->id, $this->manualQris->id)
            ->not->toContain($this->va->id)
            ->not->toContain($this->autoQris->id);
    });

    it('#2 checkout ditolak di server walau id metode VA dikirim paksa, tanpa transaksi dan stok berkurang', function () {
        Livewire::test(Pos::class)
            ->call('addToOrder', $this->product->id)
            ->set('payment_method_id', $this->va->id)
            ->call('checkout')
            ->assertSet('showConfirmationModal', false);

        expect(PosTransaction::count())->toBe(0)
            ->and($this->product->refresh()->stock_quantity)->toBe(50);
    });

    it('#2 katalog kasir offline juga tidak memuat metode VA/otomatis', function () {
        $catalog = app(PosOfflineCatalogBuilder::class)->build((int) $this->cooperative->id);
        $ids = collect($catalog['payment_methods'] ?? [])->pluck('id')->all();

        expect($ids)->toContain($this->cash->id)
            ->not->toContain($this->va->id)
            ->not->toContain($this->autoQris->id);
    });
});

it('#5c jurnal pelunasan kredit yang gagal tercatat, lalu dibuat setelah akun dilengkapi', function () {
    creditCheckout(2);
    $receivable = MemberReceivable::sole();

    ChartOfAccount::query()->where('code', '1101')->delete();

    $payment = $this->service->receivePayment($this->member, 50000, MemberReceivablePayment::METHOD_CASH, $this->user);
    $payment = $payment instanceof MemberReceivablePayment ? $payment : MemberReceivablePayment::query()->latest('id')->firstOrFail();

    $failure = JournalFailure::query()->unresolved()->where('kind', JournalFailure::KIND_CREDIT_PAYMENT)->sole();
    expect($failure->source_id)->toBe($payment->id)->and($failure->reason)->toContain('1101');

    ChartOfAccount::create([
        'cooperative_id' => null, 'code' => '1101', 'name' => 'Kas', 'account_type' => 'asset', 'category' => 'Test',
        'normal_balance' => 'debit', 'cash_flow_category' => 'operating', 'level' => 1, 'order' => 1, 'is_active' => true,
    ]);

    app(JournalFailureService::class)->sweep();

    expect($failure->fresh()->isResolved())->toBeTrue()
        ->and(JournalEntry::where('reference_type', MemberReceivablePayment::class)->where('reference_id', $payment->id)->exists())->toBeTrue();
});

/** Saldo akun menurut semua jurnal otomatis (debit - kredit). */
function ledgerBalance(string $code): float
{
    $details = JournalEntryDetail::where('chart_of_account_id', ChartOfAccount::where('code', $code)->value('id'));

    return (float) (clone $details)->sum('debit_amount') - (float) $details->sum('credit_amount');
}

function writeOffSole(): void
{
    test()->service->writeOff(MemberReceivable::sole(), test()->user, 'Macet', 'SK-1', (int) ChartOfAccount::where('code', '5299')->value('id'));
}

it('menahan penghapusan anggota yang masih berutang, dan mengizinkannya setelah lunas', function () {
    creditCheckout(4);

    expect(fn () => $this->member->delete())->toThrow(RuntimeException::class, 'masih punya tagihan belanja kredit Rp 200.000')
        ->and($this->member->fresh()->trashed())->toBeFalse();

    $this->service->receivePayment($this->member, 200000, MemberReceivablePayment::METHOD_CASH, $this->user, shift: $this->shift);
    $this->member->delete();

    expect(Member::find($this->member->id))->toBeNull();
});

it('menolak membatalkan pelunasan yang tagihannya sudah dihapus buku', function () {
    creditCheckout(4);
    $payment = $this->service->receivePayment($this->member, 50000, MemberReceivablePayment::METHOD_CASH, $this->user, shift: $this->shift);
    writeOffSole();

    expect(fn () => $this->service->cancelPayment($payment, $this->user, 'Salah input'))->toThrow(RuntimeException::class, 'sudah dihapus buku')
        ->and($payment->refresh()->status)->toBe(MemberReceivablePayment::STATUS_CONFIRMED)
        ->and($this->service->ledger($this->member)->last()['balance'])->toBe(0.0)
        ->and(ledgerBalance('1103'))->toBe(0.0);
});

it('menolak menghapus atau membatalkan transaksi yang tagihannya sudah dihapus buku', function (Closure $change) {
    creditCheckout(4);
    writeOffSole();

    expect(fn () => $change(PosTransaction::sole()))->toThrow(RuntimeException::class, 'sudah dihapus buku')
        ->and(PosTransaction::sole()->status)->toBe('completed')
        ->and($this->product->refresh()->stock_quantity)->toBe(46)
        ->and(ledgerBalance('1103'))->toBe(0.0);
})->with([
    'hapus' => [fn (PosTransaction $transaction) => $transaction->delete()],
    'hapus permanen' => [fn (PosTransaction $transaction) => $transaction->forceDelete()],
    'batal' => [fn (PosTransaction $transaction) => $transaction->update(['status' => 'cancelled'])],
    'retur' => [fn (PosTransaction $transaction) => app(PosRefundService::class)->refund($transaction, test()->user, 'Rusak')],
]);

it('membukukan lagi piutang saat transaksi kredit dipulihkan, berapa kali pun', function (Closure $off, Closure $on) {
    creditCheckout(4);

    foreach ([1, 2] as $round) {
        $off(PosTransaction::sole());
        expect(ledgerBalance('1103'))->toBe(0.0)->and($this->service->outstandingTotal($this->member->id))->toBe(0.0);

        $on(PosTransaction::withTrashed()->sole());
        expect(ledgerBalance('1103'))->toBe(200000.0)
            ->and(ledgerBalance('4101'))->toBe(-200000.0)
            ->and(ledgerBalance('1111'))->toBe(-160000.0)
            ->and($this->service->outstandingTotal($this->member->id))->toBe(200000.0);
    }
})->with([
    'hapus lalu pulihkan' => [fn (PosTransaction $t) => $t->delete(), fn (PosTransaction $t) => $t->restore()],
    'batal lalu aktif lagi' => [fn (PosTransaction $t) => $t->update(['status' => 'cancelled']), fn (PosTransaction $t) => $t->update(['status' => 'completed'])],
]);

it('memajukan tagihan lama yang masih terbuka ke tanggal 20 tanpa membuat anggota mendadak menunggak', function (string $status, string $before, string $after) {
    $this->travelTo('2026-12-25 10:00:00');
    creditCheckout(1);
    MemberReceivable::sole()->forceFill(['due_date' => $before, 'status' => $status])->save();

    (require database_path('migrations/2026_12_25_090000_move_open_member_receivable_due_dates_to_20.php'))->up();

    expect(MemberReceivable::sole()->due_date->toDateString())->toBe($after);
})->with([
    'terbuka, belum lewat' => ['open', '2027-01-25', '2027-01-20'],
    'terbuka, tanggal 20 sudah lewat' => ['open', '2026-12-25', '2026-12-25'],
    'sudah lunas' => ['paid', '2027-01-25', '2027-01-25'],
]);

it('retur belanja yang dilunasi transfer meminta laci, dan laci itu berkurang', function () {
    creditCheckout(4);
    $payment = $this->service->receivePayment($this->member, 200000, MemberReceivablePayment::METHOD_BANK_TRANSFER, $this->user, reference: 'TF-1');
    $this->service->confirmPayment($payment, $this->user);
    $before = expectedCash();

    expect(app(PosRefundService::class)->needsRefundSource(PosTransaction::sole()))->toBeTrue();
    app(PosRefundService::class)->refund(PosTransaction::sole(), $this->user, 'Rusak', $this->shift->id);

    $refund = MemberReceivablePayment::where('direction', MemberReceivablePayment::DIRECTION_REFUND)->sole();
    expect($refund->pos_shift_id)->toBe($this->shift->id)
        ->and(expectedCash())->toBe($before - 200000.0)
        ->and(ledgerBalance('1101'))->toBe(-200000.0)
        ->and(ledgerBalance('1103'))->toBe(0.0);
});

it('menahan hapus buku selama transfer pelunasannya menunggu konfirmasi', function () {
    creditCheckout(4);
    $payment = $this->service->receivePayment($this->member, 50000, MemberReceivablePayment::METHOD_BANK_TRANSFER, $this->user, reference: 'TF-1');

    expect(fn () => writeOffSole())->toThrow(RuntimeException::class, 'menunggu konfirmasi')
        ->and(MemberReceivable::sole()->status)->toBe(MemberReceivable::STATUS_OPEN);

    $this->service->confirmPayment($payment, $this->user);
    writeOffSole();

    expect(MemberReceivable::sole()->status)->toBe(MemberReceivable::STATUS_WRITTEN_OFF)
        ->and(ledgerBalance('5299'))->toBe(150000.0);
});

it('menolak mengaktifkan lagi transaksi kredit milik anggota yang sudah dihapus', function (Closure $off, Closure $on) {
    creditCheckout(4);
    $off(PosTransaction::sole());
    $this->member->delete();
    $before = PosTransaction::withTrashed()->sole();

    expect(fn () => $on(PosTransaction::withTrashed()->sole()))->toThrow(RuntimeException::class, 'anggotanya sudah dihapus');

    $after = PosTransaction::withTrashed()->sole();
    expect($after->status)->toBe($before->status)
        ->and($after->trashed())->toBe($before->trashed())
        ->and($this->product->refresh()->stock_quantity)->toBe(50);

    $this->member->restore();
    $on(PosTransaction::withTrashed()->sole());
    expect($this->service->outstandingTotal($this->member->id))->toBe(200000.0);
})->with([
    'hapus lalu pulihkan' => [fn (PosTransaction $t) => $t->delete(), fn (PosTransaction $t) => $t->restore()],
    'batal lalu aktif lagi' => [fn (PosTransaction $t) => $t->update(['status' => 'cancelled']), fn (PosTransaction $t) => $t->update(['status' => 'completed'])],
]);

it('membuat ulang jurnal pelunasan yang gagal walau pembayarannya sudah dialihkan ke tagihan lain', function () {
    creditCheckout(4);
    creditCheckout(2);
    $first = PosTransaction::orderBy('id')->first();
    $cash = ChartOfAccount::where('code', '1101')->sole();
    $cash->update(['code' => '1101-X']);

    $payment = $this->service->receivePayment($this->member, 50000, MemberReceivablePayment::METHOD_CASH, $this->user, shift: $this->shift);
    app(PosRefundService::class)->refund($first, $this->user, 'Rusak');
    $cash->update(['code' => '1101']);

    $failure = JournalFailure::query()->unresolved()->where('kind', JournalFailure::KIND_CREDIT_PAYMENT)->sole();
    expect($payment->allocations()->count())->toBe(2)
        ->and(app(JournalFailureService::class)->retry($failure))->toBeTrue()
        ->and(ledgerBalance('1101'))->toBe(50000.0)
        ->and(ledgerBalance('1103'))->toBe($this->service->outstandingTotal($this->member->id));
});
