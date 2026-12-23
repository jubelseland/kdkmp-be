<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\JournalFailures\JournalFailureResource;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\DeliverySetting;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\JournalFailure;
use App\Models\Member;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\AutoJournalService;
use App\Services\JournalFailureService;
use Illuminate\Support\Facades\DB;

/**
 * Jurnal pesanan online harus seimbang, memakai akun koperasi sendiri, dan kegagalannya tidak boleh senyap.
 */
function journalAddAccount(string $code, string $type, string $normal, ?int $cooperativeId = null): ChartOfAccount
{
    return ChartOfAccount::create([
        'cooperative_id' => $cooperativeId,
        'code' => $code,
        'name' => 'Akun '.$code,
        'account_type' => $type,
        'category' => 'Test',
        'normal_balance' => $normal,
        'cash_flow_category' => 'operating',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
    ]);
}

function journalMakeCompletedOrder(Cooperative $cooperative, float $deliveryFee = 10000, string $status = 'completed'): Order
{
    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);
    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $user->id,
        'full_name' => 'Anggota Jurnal',
        'member_number' => 'MJ-'.uniqid(),
        'membership_status' => 'active',
        'phone' => '0812'.random_int(10000000, 99999999),
    ]);
    $store = Store::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Gerai Jurnal',
        'slug' => 'gerai-jurnal-'.uniqid(),
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);
    $product = Product::create([
        'cooperative_id' => $cooperative->id,
        'store_id' => $store->id,
        'name' => 'Beras',
        'slug' => 'beras-'.uniqid(),
        'sku' => 'B-'.uniqid(),
        'unit' => 'pcs',
        'type' => 'grocery',
        'purchase_price' => 40000,
        'selling_price' => 50000,
        'stock_quantity' => 10,
        'is_active' => true,
    ]);

    // Dibuat pending dulu supaya jurnal baru dicoba setelah detail barang ada.
    $order = Order::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'subtotal' => 50000,
        'delivery_fee' => $deliveryFee,
        'total_amount' => 50000 + $deliveryFee,
        'delivery_type' => 'delivery',
        'status' => 'pending',
        'order_date' => now(),
    ]);

    OrderDetail::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'store_id' => $store->id,
        'product_name' => 'Beras',
        'unit_price' => 50000,
        'quantity' => 1,
        'subtotal' => 50000,
        'cost_price' => 40000,
    ]);

    if ($status !== 'pending') {
        $order->update(['status' => $status]);
    }

    return $order->fresh();
}

function journalJournalTotals(Order $order): array
{
    $journal = JournalEntry::query()->where('reference_type', Order::class)->where('reference_id', $order->id)->firstOrFail();

    return [
        'debit' => (float) JournalEntryDetail::where('journal_entry_id', $journal->id)->sum('debit_amount'),
        'credit' => (float) JournalEntryDetail::where('journal_entry_id', $journal->id)->sum('credit_amount'),
        'accounts' => JournalEntryDetail::where('journal_entry_id', $journal->id)->pluck('chart_of_account_id')->all(),
    ];
}

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    foreach ([['1101', 'asset', 'debit'], ['1111', 'asset', 'debit'], ['4101', 'revenue', 'credit'], ['4102', 'revenue', 'credit'], ['5101', 'expense', 'debit']] as [$code, $type, $normal]) {
        journalAddAccount($code, $type, $normal);
    }

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Jurnal', 'slug' => 'koperasi-jurnal', 'village_id' => 1, 'status' => 'active', 'type' => CooperativeType::Umum,
    ]);
    DeliverySetting::create([
        'cooperative_id' => $this->cooperative->id, 'price_per_km' => 3000, 'minimum_distance_km' => 2, 'minimum_fee' => 10000,
        'weight_threshold_kg' => 100, 'additional_fee' => 0, 'is_active' => true, 'courier_share_percentage' => 60,
    ]);
});

it('#5a jurnal pesanan seimbang walau akun Pendapatan Jasa Kurir dan Hutang Kurir belum ada', function () {
    $order = journalMakeCompletedOrder($this->cooperative);

    $totals = journalJournalTotals($order);

    // Debit = kas 60.000 + HPP 40.000; kredit = penjualan/ongkir 60.000 + persediaan 40.000.
    expect($totals['debit'])->toBe(100000.0)->and($totals['credit'])->toBe(100000.0);
});

it('#5a jurnal pesanan seimbang bila hanya Hutang Kurir yang ada', function () {
    journalAddAccount('2116', 'liability', 'credit');

    $totals = journalJournalTotals(journalMakeCompletedOrder($this->cooperative));

    // Debit = kas 60.000 + HPP 40.000; kredit = penjualan/ongkir 60.000 + persediaan 40.000.
    expect($totals['debit'])->toBe(100000.0)->and($totals['credit'])->toBe(100000.0);
});

it('#5a bagian koperasi dan kurir dari ongkir masuk akunnya masing-masing', function () {
    $hutang = journalAddAccount('2116', 'liability', 'credit');
    $jasa = journalAddAccount('4111', 'revenue', 'credit');

    $order = journalMakeCompletedOrder($this->cooperative);
    $journal = JournalEntry::where('reference_type', Order::class)->where('reference_id', $order->id)->firstOrFail();
    $credit = fn (int $accountId) => (float) JournalEntryDetail::where('journal_entry_id', $journal->id)->where('chart_of_account_id', $accountId)->sum('credit_amount');

    expect($credit($hutang->id))->toBe(6000.0)   // 60% dari ongkir 10.000
        ->and($credit($jasa->id))->toBe(4000.0)
        ->and(journalJournalTotals($order)['credit'])->toBe(journalJournalTotals($order)['debit']);
});

it('#5b jurnal memakai akun koperasi sendiri, bukan akun koperasi lain dengan kode sama', function () {
    $other = Cooperative::create([
        'name' => 'Koperasi Lain', 'slug' => 'koperasi-lain', 'village_id' => 1, 'status' => 'active', 'type' => CooperativeType::Umum,
    ]);
    // Akun koperasi lain dibuat lebih dulu daripada akun milik koperasi ini.
    $foreignCash = journalAddAccount('1101', 'asset', 'debit', $other->id);
    $ownCash = journalAddAccount('1101', 'asset', 'debit', $this->cooperative->id);

    $order = journalMakeCompletedOrder($this->cooperative);

    expect(journalJournalTotals($order)['accounts'])->toContain($ownCash->id)->not->toContain($foreignCash->id);
});

it('#5b koperasi tanpa akun sendiri jatuh ke akun bawaan, bukan akun koperasi lain', function () {
    $other = Cooperative::create([
        'name' => 'Koperasi Lain', 'slug' => 'koperasi-lain', 'village_id' => 1, 'status' => 'active', 'type' => CooperativeType::Umum,
    ]);
    $foreign = journalAddAccount('4101', 'revenue', 'credit', $other->id);
    $global = ChartOfAccount::whereNull('cooperative_id')->where('code', '4101')->firstOrFail();

    expect(AutoJournalService::accountFor('4101', $this->cooperative->id)?->id)->toBe($global->id)
        ->and(AutoJournalService::accountFor('4101', $other->id)?->id)->toBe($foreign->id);
});

it('#5c jurnal yang gagal dicatat dengan penyebabnya, lalu dibuat otomatis oleh sapuan setelah akun dilengkapi', function () {
    ChartOfAccount::where('code', '5101')->delete();

    $order = journalMakeCompletedOrder($this->cooperative);

    $failure = JournalFailure::query()->unresolved()->sole();
    expect($failure->kind)->toBe(JournalFailure::KIND_ORDER_SALE)
        ->and($failure->source_id)->toBe($order->id)
        ->and($failure->cooperative_id)->toBe($this->cooperative->id)
        ->and($failure->reason)->toContain('5101')
        ->and(JournalEntry::where('reference_type', Order::class)->count())->toBe(0);

    // Akun masih kurang: dicoba ulang tetap gagal dan hitungan percobaan naik.
    expect(app(JournalFailureService::class)->retry($failure))->toBeFalse()
        ->and($failure->fresh()->attempts)->toBe(2);

    journalAddAccount('5101', 'expense', 'debit');
    $result = app(JournalFailureService::class)->sweep();

    expect($result['resolved'])->toBe(1)
        ->and($failure->fresh()->isResolved())->toBeTrue()
        ->and(journalJournalTotals($order)['debit'])->toBe(100000.0);
});

it('#5c sapuan menemukan pesanan selesai yang jurnalnya tidak pernah dicoba dan tidak tercatat', function () {
    $order = journalMakeCompletedOrder($this->cooperative);
    JournalEntry::query()->where('reference_type', Order::class)->where('reference_id', $order->id)->forceDelete();
    JournalFailure::query()->delete();
    Order::query()->whereKey($order->id)->update(['updated_at' => now()->subHour()]);

    $result = app(JournalFailureService::class)->sweep();

    expect($result['found'])->toBe(1)
        ->and(JournalEntry::where('reference_type', Order::class)->where('reference_id', $order->id)->exists())->toBeTrue();
});

it('#5c kegagalan yang sumbernya sudah dibatalkan ditutup tanpa membuat jurnal', function () {
    ChartOfAccount::where('code', '5101')->delete();
    $order = journalMakeCompletedOrder($this->cooperative);
    $order->update(['status' => 'cancelled']);

    app(JournalFailureService::class)->sweep();

    expect(JournalFailure::query()->unresolved()->count())->toBe(0)
        ->and(JournalEntry::where('reference_type', Order::class)->count())->toBe(0);
});

it('#5c halaman Jurnal Gagal hanya memuat kegagalan koperasinya sendiri', function () {
    ChartOfAccount::where('code', '5101')->delete();
    journalMakeCompletedOrder($this->cooperative);

    $other = Cooperative::create([
        'name' => 'Koperasi Lain', 'slug' => 'koperasi-lain', 'village_id' => 1, 'status' => 'active', 'type' => CooperativeType::Umum,
    ]);
    journalMakeCompletedOrder($other);

    $user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $this->actingAs($user);

    expect(JournalFailure::query()->unresolved()->count())->toBe(2)
        ->and(JournalFailureResource::getEloquentQuery()->count())->toBe(1);
});
