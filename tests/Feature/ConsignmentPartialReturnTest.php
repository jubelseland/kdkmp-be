<?php

use App\Enums\SavingBalanceScope;
use App\Filament\Resources\PosTransactions\Actions\RefundPosTransactionAction;
use App\Filament\Resources\PosTransactions\Pages\ListPosTransactions;
use App\Livewire\Pos;
use App\Models\ConsignmentEntry;
use App\Models\MemberReceivable;
use App\Models\MemberReceivablePayment;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Services\MemberCreditService;
use App\Services\PosRefundService;
use App\Services\PosShiftService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Support\ConsignmentWorld;

/** Retur sebagian: barang lain di struk yang sama tetap bisa dikembalikan. */
beforeEach(function () {
    $this->world = ConsignmentWorld::create();
    $this->rice = $this->world->ownProduct();
    $this->chips = $this->world->product();
    $this->item = $this->world->receive($this->chips, 10)->items->sole();
});

/** @param  array<int, int>  $quantities  [nomor produk => jumlah kembali] */
function returnGoods(PosTransaction $sale, array $quantities, ?int $shiftId = null): ?PosTransaction
{
    $lines = $sale->details()->pluck('id', 'product_id');

    return app(PosRefundService::class)->refundItems(
        $sale,
        test()->world->manager,
        'Tidak jadi',
        collect($quantities)->mapWithKeys(fn (int $quantity, int $productId): array => [$lines[$productId] => $quantity])->all(),
        $shiftId,
    );
}

it('mengembalikan satu dari tiga bungkus dan menyisakan barang lain di struk pengganti', function () {
    $sale = $this->world->sell([[$this->rice, 1], [$this->chips, 3]], discount: '5.000');
    $replacement = returnGoods($sale, [$this->chips->id => 1]);

    expect($sale->refresh()->status)->toBe('refunded')
        ->and($replacement->transaction_number)->toBe($sale->transaction_number.'-R1')
        ->and((float) $replacement->total_amount)->toBe(69000.0)
        ->and($replacement->transaction_date->toDateString())->toBe($sale->transaction_date->toDateString())
        ->and($this->world->journal($sale))->toBe([])
        ->and($this->world->journal($replacement))->toEqual([
            '1101' => 69000.0, '1111' => -40000.0, '2107' => -20000.0, '4102' => -45000.0, '4110' => -4000.0, '5101' => 40000.0,
        ])
        ->and($this->chips->refresh()->stock_quantity)->toBe(8)
        ->and($this->world->layerTotal($this->chips))->toBe(8)
        ->and($this->rice->refresh()->stock_quantity)->toBe(49)
        ->and((float) ConsignmentEntry::sum('amount'))->toBe(20000.0)
        ->and(app(PosShiftService::class)->summarize($this->world->shift)['expected_cash'])->toBe(69000.0);

    // Struk pengganti bisa diretur lagi, dan nomor transaksi harian tetap berurutan.
    expect(returnGoods($replacement, [$this->chips->id => 1])->transaction_number)->toBe($sale->transaction_number.'-R2')
        ->and($this->world->sell([[$this->rice, 1]])->transaction_number)->toEndWith('0002');
});

it('memproses retur semua barang sebagai retur penuh', function () {
    $sale = $this->world->sell([[$this->chips, 2]]);

    expect(returnGoods($sale, [$this->chips->id => 2]))->toBeNull()
        ->and($sale->refresh()->status)->toBe('refunded')
        ->and(PosTransaction::count())->toBe(1);
});

it('menolak jumlah retur yang tidak masuk akal', function (int $quantity) {
    $sale = $this->world->sell([[$this->chips, 2]]);

    expect(fn () => returnGoods($sale, [$this->chips->id => $quantity]))->toThrow(RuntimeException::class);
    expect($sale->refresh()->status)->toBe('completed');
})->with([0, 3, -1]);

it('tetap menerima barang lain walau titipannya sudah kedaluwarsa, dan mencatatnya di setoran yang sama', function () {
    $cake = $this->world->product('Bolu Kukus', ['category' => 'wet_food']);
    $old = $this->world->receive($cake, 5, 'today')->items->sole();
    $sale = $this->world->sell([[$this->rice, 1], [$cake, 1]]);
    $this->travel(2)->days();
    $this->world->receive($cake, 5, '+3 days');

    expect(fn () => returnGoods($sale, [$cake->id => 1]))->toThrow(RuntimeException::class, 'Bolu Kukus');

    $replacement = returnGoods($sale, [$this->rice->id => 1]);
    expect((float) $replacement->total_amount)->toBe(12000.0)
        ->and(ConsignmentEntry::where('pos_transaction_id', $replacement->id)->sole()->consignment_receipt_item_id)->toBe($old->id)
        ->and($cake->refresh()->stock_quantity)->toBe(9)
        ->and($this->rice->refresh()->stock_quantity)->toBe(50);
});

it('mengeluarkan uang dari laci yang dipilih sebesar barang yang kembali bila shift asal sudah ditutup', function () {
    $sale = $this->world->sell([[$this->rice, 1], [$this->chips, 1]]);
    $this->world->shift->update(['closed_at' => now(), 'status' => 'closed']);
    $drawer = openPosShift($this->world->clerk, 100000);

    returnGoods($sale, [$this->chips->id => 1], $drawer->id);

    expect(app(PosShiftService::class)->summarize($drawer)['expected_cash'])->toBe(88000.0);
});

it('menyisakan tagihan kredit sebesar barang yang tidak dikembalikan, beserta pembayarannya', function () {
    $credit = $this->world->paymentMethod('Kredit anggota', PaymentMethod::TYPE_MEMBER_CREDIT);
    $buyer = $this->world->member('Budi');
    $service = app(MemberCreditService::class);
    $service->setLimit($buyer, 62_000, $this->world->manager, 'Limit awal');
    $this->world->grant($this->world->manager, MemberCreditService::PERMISSION_SELL);
    $sale = $this->world->sell([[$this->rice, 1], [$this->chips, 1]], method: $credit, buyer: $buyer);
    $service->receivePayment($buyer, 20_000, MemberReceivablePayment::METHOD_CASH, $this->world->manager, shift: $this->world->shift);

    $replacement = returnGoods($sale, [$this->chips->id => 1]);
    $receivable = MemberReceivable::where('pos_transaction_id', $replacement->id)->sole();

    expect((float) $receivable->amount)->toBe(50000.0)
        ->and((float) $receivable->outstanding_amount)->toBe(30000.0)
        ->and($service->outstandingTotal($buyer->id))->toBe(30000.0)
        ->and(MemberReceivablePayment::where('direction', MemberReceivablePayment::DIRECTION_REFUND)->count())->toBe(0)
        ->and($this->world->journal($replacement))->toHaveKey('1103');
});

it('menawarkan pilihan barang di halaman transaksi', function () {
    $sale = $this->world->sell([[$this->rice, 1], [$this->chips, 2]]);
    $lines = $sale->details()->pluck('id', 'product_id');
    $this->world->grant($this->world->manager, 'ViewAny:PosTransaction', 'View:PosTransaction', 'Update:PosTransaction', 'Refund:PosTransaction');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->world->cooperative);
    $this->actingAs($this->world->manager);

    Livewire::test(ListPosTransactions::class)
        ->callTableAction('mark_as_refunded', $sale, [
            'returned' => [$lines[$this->rice->id] => 0, $lines[$this->chips->id] => 1],
            'refund_reason' => 'Remuk',
        ])
        ->assertHasNoTableActionErrors();

    expect((float) PosTransaction::latest('id')->first()->total_amount)->toBe(62000.0);
});

it('hanya menyuruh kasir menyerahkan uang bila uangnya memang belum kembali sendiri', function (string $type, string $expected) {
    $sale = $this->world->sell([[$this->chips, 2]]);
    $sale->paymentMethod->update(['type' => $type]);
    $replacement = new PosTransaction(['transaction_number' => 'TRX1-R1', 'total_amount' => 12000]);

    expect(RefundPosTransactionAction::partialRefundMessage($sale->refresh(), $replacement))->toBe($expected);
})->with([
    'tunai' => ['cash', 'Kembalikan Rp 12.000 ke pembeli. Barang lain pindah ke struk TRX1-R1.'],
    'transfer' => ['bank_transfer', 'Kembalikan Rp 12.000 ke pembeli. Barang lain pindah ke struk TRX1-R1.'],
    'saldo simpanan' => [PaymentMethod::TYPE_SAVING_BALANCE, 'Rp 12.000 sudah kembali ke simpanan pembeli, jadi tidak ada uang yang diserahkan. Barang lain pindah ke struk TRX1-R1.'],
    'kredit belum dibayar' => [PaymentMethod::TYPE_MEMBER_CREDIT, 'Belanja kreditnya berkurang Rp 12.000, jadi tidak ada uang yang diserahkan. Barang lain pindah ke struk TRX1-R1.'],
]);

it('menyuruh kasir menyerahkan hanya kelebihan bayar untuk belanja kredit yang sudah dibayar', function () {
    $credit = $this->world->paymentMethod('Kredit anggota', PaymentMethod::TYPE_MEMBER_CREDIT);
    $buyer = $this->world->member('Budi');
    $service = app(MemberCreditService::class);
    $service->setLimit($buyer, 62_000, $this->world->manager, 'Limit awal');
    $this->world->grant($this->world->manager, MemberCreditService::PERMISSION_SELL);
    $sale = $this->world->sell([[$this->rice, 1], [$this->chips, 1]], method: $credit, buyer: $buyer);
    $service->receivePayment($buyer, 55_000, MemberReceivablePayment::METHOD_CASH, $this->world->manager, shift: $this->world->shift);

    $replacement = returnGoods($sale, [$this->chips->id => 1], $this->world->shift->id);

    expect((float) MemberReceivablePayment::where('direction', MemberReceivablePayment::DIRECTION_REFUND)->sum('amount'))->toBe(5000.0)
        ->and(RefundPosTransactionAction::partialRefundMessage($sale->refresh(), $replacement))
        ->toBe('Belanja kreditnya berkurang Rp 12.000. Kembalikan kelebihan bayarnya Rp 5.000 ke pembeli. Barang lain pindah ke struk '.$replacement->transaction_number.'.');
});

it('mengembalikan ke Simpanan hanya sebesar barang yang kembali', function () {
    $buyer = $this->world->member('Budi Pembeli');
    $buyer->forceFill(['payment_pin' => Hash::make('482915'), 'payment_pin_set_at' => now()])->save();
    $type = SavingType::create([
        'cooperative_id' => $this->world->cooperative->id, 'name' => 'Simpanan Sukarela', 'code' => 'SS', 'minimum_amount' => 0,
        'is_mandatory' => false, 'is_withdrawable' => true, 'is_active' => true,
    ]);
    $account = SavingAccount::create([
        'cooperative_id' => $this->world->cooperative->id, 'member_id' => $buyer->id, 'saving_type_id' => $type->id,
        'account_number' => 'SS-1', 'balance' => 100000, 'opened_date' => today(), 'status' => 'active',
    ]);
    $method = $this->world->paymentMethod('Saldo Simpanan', PaymentMethod::TYPE_SAVING_BALANCE);
    $method->update(['saving_balance_scope' => SavingBalanceScope::Voluntary]);

    session()->flush();
    $this->actingAs($this->world->manager);
    Livewire::test(Pos::class)
        ->set('member_id', $buyer->id)
        ->call('addToOrder', $this->chips->id)
        ->call('syncLineQuantity', 0, 3)
        ->set('payment_method_id', $method->id)
        ->set('saving_account_id', $account->id)
        ->call('checkout', null, '482915')
        ->assertHasNoErrors();
    $sale = PosTransaction::query()->latest('id')->firstOrFail();
    expect((float) $account->refresh()->balance)->toBe(64000.0);

    $replacement = returnGoods($sale, [$this->chips->id => 1]);

    expect((float) $account->refresh()->balance)->toBe(76000.0)
        ->and((float) $replacement->total_amount)->toBe(24000.0)
        ->and((float) ConsignmentEntry::sum('amount'))->toBe(20000.0)
        ->and($this->world->consignmentDebt())->toBe(20000.0);
});
