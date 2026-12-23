<?php

use App\Enums\CooperativeType;
use App\Enums\SavingBalanceScope;
use App\Exceptions\SavingOperationException;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingBalancePayment;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\User;
use App\Services\SavingBalancePaymentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-bayar-saldo-'.uniqid(),
        'name' => 'Koperasi Bayar Saldo',
        'legal_number' => 'AHU-BAYAR-001',
        'established_date' => '2020-01-15',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Anggota Bayar',
        'member_number' => 'M-BAYAR-001',
        'membership_status' => 'active',
        'gender' => 'male',
        'phone' => '081234567890',
    ]);

    $this->method = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Saldo Simpanan',
        'type' => PaymentMethod::TYPE_SAVING_BALANCE,
        'saving_balance_scope' => SavingBalanceScope::Voluntary,
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $this->account = bayarAccount('Simpanan Sukarela', 100000);

    // Belanja apa pun bisa menjadi payable; pembayaran sungguhan diuji bersama pesanan dan POS di tahap berikutnya.
    $this->payable = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $this->service = app(SavingBalancePaymentService::class);
});

function bayarAccount(string $typeName, float $balance, array $typeOverrides = [], ?Member $member = null): SavingAccount
{
    $type = SavingType::create(array_merge([
        'cooperative_id' => test()->cooperative->id,
        'name' => $typeName,
        'code' => strtoupper(str_replace(' ', '-', $typeName)).'-'.uniqid(),
        'minimum_amount' => 0,
        'is_mandatory' => false,
        'is_withdrawable' => true,
        'is_active' => true,
    ], $typeOverrides));

    return SavingAccount::create([
        'cooperative_id' => test()->cooperative->id,
        'member_id' => ($member ?? test()->member)->id,
        'saving_type_id' => $type->id,
        'account_number' => 'ACC-'.uniqid(),
        'balance' => $balance,
        'total_deposits' => $balance,
        'total_withdrawals' => 0,
    ]);
}

function bayar(float $amount = 30000, ?SavingAccount $account = null, ?Model $payable = null): SavingBalancePayment
{
    $test = test();

    return $test->service->pay($test->member, $payable ?? $test->payable, $test->method, ($account ?? $test->account)->id, $amount, 'Pembayaran uji');
}

it('memotong saldo, mencatat transaksi simpanan bertanda, dan menautkan pembayaran', function () {
    $payment = bayar(30000);

    $account = $this->account->fresh();
    $transaction = SavingTransaction::findOrFail($payment->saving_transaction_id);

    expect((float) $account->balance)->toBe(70000.0)
        ->and((float) $account->total_withdrawals)->toBe(30000.0)
        ->and((float) $payment->amount)->toBe(30000.0)
        ->and($payment->payable_id)->toBe($this->payable->id)
        ->and($payment->isRefunded())->toBeFalse()
        ->and($transaction->transaction_type)->toBe('penarikan')
        ->and((float) $transaction->balance_before)->toBe(100000.0)
        ->and((float) $transaction->balance_after)->toBe(70000.0)
        ->and($transaction->confirmation_status)->toBe('confirmed')
        ->and($transaction->description)->toContain(SavingBalancePaymentService::PAYMENT_MARKER)
        ->and($transaction->payment_method_id)->toBe($this->method->id);

    // Tidak boleh terjurnal sebagai penarikan kas.
    expect(JournalEntry::query()->where('reference_type', SavingTransaction::class)->where('reference_id', $transaction->id)->count())->toBe(0);
});

it('mengizinkan membayar seluruh saldo tetapi menolak lebih dari saldo', function () {
    expect(fn () => bayar(100001))->toThrow(SavingOperationException::class);

    try {
        bayar(100001);
    } catch (SavingOperationException $e) {
        expect($e->errorCode)->toBe('saving_balance.insufficient');
    }

    bayar(100000);

    expect((float) $this->account->fresh()->balance)->toBe(0.0);
});

it('tidak memakai saldo yang tertahan penarikan yang belum dicairkan', function () {
    SavingWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->account->id,
        'amount' => 80000,
        'reason' => 'Keperluan anggota',
        'status' => 'requested',
        'request_date' => '2026-07-17',
    ]);

    expect(fn () => bayar(30000))->toThrow(SavingOperationException::class, 'tidak cukup');

    bayar(20000);

    expect((float) $this->account->fresh()->balance)->toBe(80000.0);
});

it('menolak rekening wajib, tak bisa ditarik, di luar cakupan, atau milik anggota lain', function (string $case) {
    $account = match ($case) {
        'wajib' => bayarAccount('Simpanan Wajib', 50000, ['is_mandatory' => true]),
        'tak-bisa-ditarik' => bayarAccount('Simpanan Sukarela Beku', 50000, ['is_withdrawable' => false]),
        'di-luar-cakupan' => bayarAccount('Simpanan Berjangka', 50000),
        'anggota-lain' => bayarAccount('Simpanan Sukarela Lain', 50000, member: Member::create([
            'cooperative_id' => $this->cooperative->id,
            'full_name' => 'Anggota Lain',
            'member_number' => 'M-LAIN-001',
            'membership_status' => 'active',
            'gender' => 'male',
            'phone' => '081200000011',
        ])),
    };

    $expected = $case === 'anggota-lain' ? 'saving_balance.account_not_found' : 'saving_balance.account_not_allowed';

    try {
        bayar(10000, $account);
        $this->fail('Seharusnya ditolak');
    } catch (SavingOperationException $e) {
        expect($e->errorCode)->toBe($expected);
    }

    expect((float) $account->fresh()->balance)->toBe(50000.0)
        ->and(SavingBalancePayment::count())->toBe(0);
})->with(['wajib', 'tak-bisa-ditarik', 'di-luar-cakupan', 'anggota-lain']);

it('menolak metode nonaktif, bukan saldo simpanan, atau milik koperasi lain', function () {
    $inactive = tap($this->method)->update(['is_active' => false]);

    $call = fn (PaymentMethod $method) => $this->service->pay($this->member, $this->payable, $method, $this->account->id, 10000, 'Uji');

    expect(fn () => $call($inactive->fresh()))->toThrow(SavingOperationException::class, 'tidak tersedia');

    $cash = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id, 'name' => 'Tunai', 'type' => 'cash', 'is_active' => true, 'requires_proof' => false,
    ]);
    expect(fn () => $call($cash))->toThrow(SavingOperationException::class, 'tidak tersedia');

    $other = Cooperative::create([
        'village_id' => null, 'slug' => 'koperasi-lain-'.uniqid(), 'name' => 'Koperasi Lain',
        'type' => CooperativeType::Umum, 'status' => 'active',
    ]);
    $foreign = PaymentMethod::create([
        'cooperative_id' => $other->id, 'name' => 'Saldo Lain', 'type' => PaymentMethod::TYPE_SAVING_BALANCE,
        'saving_balance_scope' => SavingBalanceScope::Voluntary, 'is_active' => true, 'requires_proof' => false,
    ]);
    expect(fn () => $call($foreign))->toThrow(SavingOperationException::class, 'tidak tersedia');

    expect((float) $this->account->fresh()->balance)->toBe(100000.0);
});

it('menolak jumlah nol dan pembayaran ganda untuk belanja yang sama', function () {
    expect(fn () => bayar(0))->toThrow(SavingOperationException::class);

    bayar(10000);

    try {
        bayar(10000);
        $this->fail('Seharusnya ditolak');
    } catch (SavingOperationException $e) {
        expect($e->errorCode)->toBe('saving_balance.already_paid');
    }

    expect((float) $this->account->fresh()->balance)->toBe(90000.0);
});

it('mengembalikan saldo sekali saja dengan transaksi pengembalian bertanda', function () {
    $payment = bayar(30000);

    $refunded = $this->service->refund($this->payable, 'Pesanan dibatalkan');

    expect($refunded)->not->toBeNull()
        ->and($refunded->isRefunded())->toBeTrue()
        ->and((float) $this->account->fresh()->balance)->toBe(100000.0)
        ->and((float) $this->account->fresh()->total_deposits)->toBe(130000.0);

    $refundTransaction = SavingTransaction::findOrFail($refunded->refund_saving_transaction_id);
    expect($refundTransaction->transaction_type)->toBe('sukarela')
        ->and((float) $refundTransaction->amount)->toBe(30000.0)
        ->and($refundTransaction->description)->toContain(SavingBalancePaymentService::PAYMENT_MARKER)
        ->and(JournalEntry::query()->where('reference_type', SavingTransaction::class)->where('reference_id', $refundTransaction->id)->count())->toBe(0);

    // Panggilan kedua tidak mengembalikan lagi.
    expect($this->service->refund($this->payable, 'Dobel'))->toBeNull()
        ->and((float) $this->account->fresh()->balance)->toBe(100000.0)
        ->and(SavingTransaction::query()->where('saving_account_id', $this->account->id)->count())->toBe(2);

    expect($payment->fresh()->isRefunded())->toBeTrue();
});

it('mengabaikan pengembalian untuk belanja yang tidak dibayar dengan saldo simpanan', function () {
    expect($this->service->refund($this->payable, 'Tidak ada'))->toBeNull()
        ->and((float) $this->account->fresh()->balance)->toBe(100000.0);
});

it('membatalkan pemotongan bila transaksi pemanggil gagal', function () {
    try {
        DB::transaction(function () {
            bayar(30000);

            throw new RuntimeException('Pembuatan pesanan gagal');
        });
    } catch (RuntimeException) {
    }

    expect((float) $this->account->fresh()->balance)->toBe(100000.0)
        ->and(SavingBalancePayment::count())->toBe(0)
        ->and(SavingTransaction::query()->where('saving_account_id', $this->account->id)->count())->toBe(0);
});
