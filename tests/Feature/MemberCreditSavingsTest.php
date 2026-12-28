<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\Member;
use App\Models\MemberReceivable;
use App\Models\MemberReceivablePayment;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\Store;
use App\Models\User;
use App\Services\AutoJournalService;
use App\Services\MemberCreditService;
use App\Services\PosRefundService;
use App\Services\SavingTransactionSettlementService;
use Illuminate\Support\Facades\DB;

/**
 * Fase 2 belanja kredit anggota: pelunasan dengan potong Simpanan Sukarela, tanpa persetujuan tertulis dan tanpa saldo minimal.
 * Anggota punya limit Rp500.000, belanja kredit Rp200.000, dan Simpanan Sukarela Rp300.000.
 */
beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    foreach ([
        ['1101', 'Kas', 'asset', 'debit'],
        ['1102', 'Bank', 'asset', 'debit'],
        ['1103', 'Piutang Usaha Gerai', 'asset', 'debit'],
        ['2101', 'Simpanan Sukarela Anggota', 'liability', 'credit'],
        ['4101', 'Penjualan pada Anggota', 'revenue', 'credit'],
        ['5101', 'Harga Pokok Penjualan', 'expense', 'debit'],
        ['1111', 'Persediaan Gerai', 'asset', 'debit'],
    ] as [$code, $name, $type, $normal]) {
        ChartOfAccount::create([
            'cooperative_id' => null, 'code' => $code, 'name' => $name, 'account_type' => $type, 'category' => 'Test',
            'normal_balance' => $normal, 'cash_flow_category' => 'operating', 'level' => 1, 'order' => 1, 'is_active' => true,
        ]);
    }

    $this->cooperative = Cooperative::create(['name' => 'Koperasi Potong', 'slug' => 'koperasi-potong', 'village_id' => 1, 'status' => 'active', 'type' => CooperativeType::Umum]);
    $this->store = Store::create(['cooperative_id' => $this->cooperative->id, 'name' => 'Gerai Potong', 'slug' => 'gerai-potong', 'store_type' => 'grocery', 'is_official' => true, 'is_active' => true]);
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->credit = PaymentMethod::create(['cooperative_id' => $this->cooperative->id, 'name' => 'Kredit anggota', 'type' => PaymentMethod::TYPE_MEMBER_CREDIT, 'is_active' => true]);
    $this->member = Member::create(['cooperative_id' => $this->cooperative->id, 'full_name' => 'Wati Anggota', 'member_number' => 'A-010', 'membership_status' => 'active', 'phone' => '081200000010']);

    $type = SavingType::create(['cooperative_id' => $this->cooperative->id, 'name' => 'Simpanan Sukarela', 'code' => 'simpanan-sukarela', 'minimum_amount' => 0, 'is_mandatory' => false, 'is_withdrawable' => true, 'is_active' => true]);
    $this->savings = SavingAccount::create(['cooperative_id' => $this->cooperative->id, 'member_id' => $this->member->id, 'saving_type_id' => $type->id, 'account_number' => 'SK-001', 'balance' => 300000, 'total_deposits' => 300000, 'total_withdrawals' => 0]);

    $this->actingAs($this->user);
    $this->service = app(MemberCreditService::class);
    $this->service->setLimit($this->member, 500000, $this->user, 'Awal');

    $transaction = PosTransaction::create([
        'cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id, 'member_id' => $this->member->id,
        'cashier_id' => $this->user->id, 'payment_method_id' => $this->credit->id, 'subtotal' => 200000, 'total_amount' => 200000, 'cash_received' => 0,
        'change_amount' => 0, 'status' => 'completed', 'transaction_date' => now(),
    ]);
    $this->sale = $transaction;
    $this->receivable = DB::transaction(fn () => $this->service->recordCreditSale($transaction, $this->user));
});

function deductSavings(float $amount)
{
    return test()->service->receivePayment(test()->member, $amount, MemberReceivablePayment::METHOD_SAVING_DEDUCTION, test()->user);
}

it('memotong simpanan tanpa persetujuan tertulis anggota', function () {
    // Tidak ada langkah persetujuan: anggota yang punya rekening dan saldo langsung bisa dipotong.
    $payment = deductSavings(50000);

    expect($payment->status)->toBe(MemberReceivablePayment::STATUS_CONFIRMED)
        ->and((float) $this->savings->refresh()->balance)->toBe(250000.0);
});

it('menolak potong simpanan bila anggota tidak punya rekening Simpanan Sukarela', function () {
    DB::table('saving_accounts')->where('id', $this->savings->id)->delete();

    expect(fn () => deductSavings(50000))->toThrow(RuntimeException::class, 'belum punya rekening Simpanan Sukarela')
        ->and(MemberReceivablePayment::count())->toBe(0);
});

it('memotong simpanan sukarela: tagihan berkurang, saldo berkurang, kas shift tidak tersentuh', function () {

    $payment = deductSavings(50000);

    $saving = SavingTransaction::sole();
    expect($payment->status)->toBe(MemberReceivablePayment::STATUS_CONFIRMED)
        ->and($payment->pos_shift_id)->toBeNull()
        ->and($payment->saving_transaction_id)->toBe($saving->id)
        ->and($saving->transaction_type)->toBe('penarikan')
        ->and((float) $saving->balance_before)->toBe(300000.0)
        ->and((float) $saving->balance_after)->toBe(250000.0)
        ->and((float) $this->savings->refresh()->balance)->toBe(250000.0)
        ->and((float) $this->savings->total_withdrawals)->toBe(50000.0)
        ->and($this->service->outstandingTotal($this->member->id))->toBe(150000.0);
});

it('memakai saldo simpanan sampai habis, tanpa saldo minimal', function () {
    $this->savings->forceFill(['balance' => 200000])->save();

    expect($this->service->savingsDeductionInfo($this->member))->toBe(['has_account' => true, 'balance' => 200000.0, 'usable' => 200000.0]);

    $payment = deductSavings(200000);

    expect((float) $this->savings->refresh()->balance)->toBe(0.0)
        ->and($this->service->outstandingTotal($this->member->id))->toBe(0.0)
        ->and($payment->status)->toBe(MemberReceivablePayment::STATUS_CONFIRMED);
});

it('menolak potong simpanan yang melebihi saldo', function () {
    $this->savings->forceFill(['balance' => 100000])->save();

    expect(fn () => deductSavings(150000))->toThrow(RuntimeException::class, 'tidak cukup')
        ->and((float) $this->savings->refresh()->balance)->toBe(100000.0)
        ->and(MemberReceivablePayment::count())->toBe(0);
});

it('tidak memotong saldo yang ditahan untuk penarikan yang belum dicairkan', function (string $status) {
    SavingWithdrawal::withoutEvents(fn () => SavingWithdrawal::forceCreate([
        'cooperative_id' => $this->cooperative->id, 'member_id' => $this->member->id, 'saving_account_id' => $this->savings->id,
        'bank_reference_number' => 'WD-1', 'member_bank_account_id' => 1, 'amount' => 250000, 'status' => $status, 'request_date' => today(),
    ]));

    $preview = $this->service->previewPayment($this->member, 100000, MemberReceivablePayment::METHOD_SAVING_DEDUCTION);
    expect($preview['max_amount'])->toBe(50000.0)
        ->and($preview['savings_held'])->toBe(250000.0)
        ->and($preview['error'])->toContain('ditahan untuk penarikan')
        ->and(fn () => deductSavings(100000))->toThrow(RuntimeException::class, 'ditahan untuk penarikan')
        ->and((float) $this->savings->refresh()->balance)->toBe(300000.0);

    deductSavings(50000);
    expect((float) $this->savings->refresh()->balance)->toBe(250000.0);
})->with(['requested', 'approved']);

it('menolak potong simpanan yang melebihi sisa piutang, walau saldo cukup', function () {
    expect(fn () => deductSavings(250000))->toThrow(RuntimeException::class, 'melebihi sisa tagihan')
        ->and((float) $this->savings->refresh()->balance)->toBe(300000.0);
});

it('menolak jumlah bayar yang tidak valid', function () {
    expect(fn () => deductSavings(0))->toThrow(RuntimeException::class, 'harus lebih dari nol')
        ->and(fn () => deductSavings(-5000))->toThrow(RuntimeException::class, 'harus lebih dari nol');
});

it('tidak lagi menerima pelunasan baru lewat potong gaji, tetapi riwayat lamanya tetap terbaca', function () {
    expect(fn () => $this->service->receivePayment($this->member, 10000, MemberReceivablePayment::METHOD_PAYROLL_DEDUCTION, $this->user))
        ->toThrow(RuntimeException::class, 'potong gaji sudah tidak tersedia');

    expect(MemberReceivablePayment::selectableMethodLabels())->not->toHaveKey(MemberReceivablePayment::METHOD_PAYROLL_DEDUCTION)
        ->and(MemberReceivablePayment::methodLabels())->toHaveKey(MemberReceivablePayment::METHOD_PAYROLL_DEDUCTION);

    // Pelunasan lama bermetode potong gaji tetap bisa dibaca di kartu piutang.
    $legacy = MemberReceivablePayment::create([
        'cooperative_id' => $this->cooperative->id, 'member_id' => $this->member->id, 'payment_number' => 'PLK-LAMA-1',
        'direction' => MemberReceivablePayment::DIRECTION_PAYMENT, 'method' => MemberReceivablePayment::METHOD_PAYROLL_DEDUCTION,
        'amount' => 20000, 'status' => MemberReceivablePayment::STATUS_CONFIRMED, 'received_by' => $this->user->id,
        'paid_at' => now(), 'confirmed_at' => now(), 'confirmed_by' => $this->user->id,
    ]);

    expect($this->service->ledger($this->member)->pluck('description')->implode(' '))->toContain('PLK-LAMA-1')
        ->and($legacy->refresh()->method)->toBe('payroll_deduction');
});

it('pratinjau pelunasan menunjukkan urutan tagihan tertua dan hasil akhirnya tanpa menyimpan apa pun', function () {
    $second = PosTransaction::create([
        'cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id, 'member_id' => $this->member->id,
        'cashier_id' => $this->user->id, 'payment_method_id' => $this->credit->id, 'subtotal' => 100000, 'total_amount' => 100000, 'cash_received' => 0,
        'change_amount' => 0, 'status' => 'completed', 'transaction_date' => now()->addDay(),
    ]);
    DB::transaction(fn () => $this->service->recordCreditSale($second, $this->user));

    $preview = $this->service->previewPayment($this->member, 250000, MemberReceivablePayment::METHOD_SAVING_DEDUCTION);

    expect($preview['outstanding'])->toBe(300000.0)
        ->and($preview['max_amount'])->toBe(300000.0)
        ->and($preview['lines'])->toHaveCount(2)
        ->and($preview['lines'][0]['applied'])->toBe(200000.0)
        ->and($preview['lines'][0]['remaining'])->toBe(0.0)
        ->and($preview['lines'][1]['applied'])->toBe(50000.0)
        ->and($preview['remaining_debt'])->toBe(50000.0)
        ->and($preview['savings_after'])->toBe(50000.0)
        ->and($preview['error'])->toBeNull();

    expect(MemberReceivablePayment::count())->toBe(0)
        ->and((float) $this->savings->refresh()->balance)->toBe(300000.0);

    $tooMuch = $this->service->previewPayment($this->member, 350000, MemberReceivablePayment::METHOD_SAVING_DEDUCTION);
    expect($tooMuch['error'])->toContain('melebihi sisa piutang')
        ->and($tooMuch['applied_total'])->toBe(0.0);
});

it('menjurnal potong simpanan sebagai Debit 2101 Kredit 1103, bukan penarikan tunai', function () {
    $payment = deductSavings(50000);

    $accountId = fn (string $code) => ChartOfAccount::where('code', $code)->value('id');

    // Jurnal bawaan transaksi simpanan dilewati; hanya jurnal pelunasan yang dibuat.
    expect(JournalEntry::where('reference_type', SavingTransaction::class)->count())->toBe(0);

    $journal = JournalEntry::where('reference_type', MemberReceivablePayment::class)->where('reference_id', $payment->id)->sole();
    expect($journal->details->firstWhere('debit_amount', '>', 0)->chart_of_account_id)->toBe($accountId('2101'))
        ->and($journal->details->firstWhere('credit_amount', '>', 0)->chart_of_account_id)->toBe($accountId('1103'))
        ->and((float) $journal->details->sum('debit_amount'))->toBe(50000.0)
        ->and((float) $journal->details->sum('credit_amount'))->toBe(50000.0);
});

it('mengembalikan saldo simpanan saat potong simpanan dibatalkan', function () {
    $payment = deductSavings(50000);

    $this->service->cancelPayment($payment, $this->user, 'Salah anggota');

    expect((float) $this->savings->refresh()->balance)->toBe(300000.0)
        ->and($this->service->outstandingTotal($this->member->id))->toBe(200000.0)
        ->and(SavingTransaction::count())->toBe(2)
        ->and(SavingTransaction::where('transaction_type', 'sukarela')->sole()->balance_after)->toEqual(300000);

    $reversal = JournalEntry::where('reference_type', MemberReceivablePayment::class)->where('notes', 'like', 'Pembalikan%')->sole();
    expect($reversal->details->firstWhere('debit_amount', '>', 0)->chart_of_account_id)->toBe(ChartOfAccount::where('code', '1103')->value('id'));
});

it('retur belanja yang dibayar dengan potong simpanan mengembalikan ke simpanan, bukan uang tunai', function () {
    deductSavings(50000);

    app(PosRefundService::class)->refund($this->sale->refresh(), $this->user, 'Batal beli');

    $refund = MemberReceivablePayment::where('direction', MemberReceivablePayment::DIRECTION_REFUND)->sole();
    expect($refund->method)->toBe(MemberReceivablePayment::METHOD_SAVING_DEDUCTION)
        ->and($refund->pos_shift_id)->toBeNull()
        ->and((float) $this->savings->refresh()->balance)->toBe(300000.0)
        ->and($this->service->outstandingTotal($this->member->id))->toBe(0.0)
        ->and(MemberReceivable::sole()->status)->toBe(MemberReceivable::STATUS_CANCELLED);

    $journal = JournalEntry::where('reference_type', MemberReceivablePayment::class)->where('reference_id', $refund->id)->sole();
    expect($journal->details->firstWhere('credit_amount', '>', 0)->chart_of_account_id)->toBe(ChartOfAccount::where('code', '2101')->value('id'));
});

it('semua jurnal seimbang dan saldo piutang 1103 sama dengan kartu piutang', function () {
    // Transaksi uji dibuat langsung, jadi jurnal penjualannya (Debit 1103 Piutang) dibuat di sini.
    AutoJournalService::createFromPosTransaction($this->sale);
    deductSavings(80000);
    $cancelled = deductSavings(20000);
    $this->service->cancelPayment($cancelled, $this->user, 'Salah input');

    foreach (JournalEntry::with('details')->get() as $journal) {
        expect(round((float) $journal->details->sum('debit_amount'), 2))->toBe(round((float) $journal->details->sum('credit_amount'), 2));
    }

    $balance1103 = (float) JournalEntryDetail::where('chart_of_account_id', ChartOfAccount::where('code', '1103')->value('id'))
        ->sum(DB::raw('debit_amount - credit_amount'));

    expect(round($balance1103, 2))->toBe(round($this->service->ledger($this->member)->last()['balance'], 2))
        ->and($balance1103)->toBe(120000.0);
});

it('tidak memotong simpanan anggota koperasi lain', function () {
    $other = Cooperative::create(['name' => 'Koperasi Lain', 'slug' => 'koperasi-lain-2', 'village_id' => 1, 'status' => 'active', 'type' => CooperativeType::Umum]);
    $outsider = User::factory()->create(['cooperative_id' => $other->id]);

    expect(fn () => $this->service->receivePayment($this->member, 10000, MemberReceivablePayment::METHOD_SAVING_DEDUCTION, $outsider))
        ->toThrow(RuntimeException::class, 'bukan anggota koperasi Anda');

    expect((float) $this->savings->refresh()->balance)->toBe(300000.0);
});

it('menolak membatalkan potongan atau pengembalian simpanan dari menu transaksi simpanan', function () {
    $payment = deductSavings(200000);
    $cancel = fn () => app(SavingTransactionSettlementService::class)->cancelLastConfirmed(SavingTransaction::latest('id')->first(), 'Salah input');

    expect($cancel)->toThrow(RuntimeException::class, 'bagian dari pelunasan kredit')
        ->and((float) $this->savings->refresh()->balance)->toBe(100000.0)
        ->and($this->service->outstandingTotal($this->member->id))->toBe(0.0);

    $this->service->cancelPayment($payment, $this->user, 'Salah input');

    // Pengembaliannya pun terkunci; saldo dan utang kembali persis seperti semula.
    expect($cancel)->toThrow(RuntimeException::class, 'bagian dari pelunasan kredit')
        ->and((float) $this->savings->refresh()->balance)->toBe(300000.0)
        ->and($this->service->outstandingTotal($this->member->id))->toBe(200000.0);
});
