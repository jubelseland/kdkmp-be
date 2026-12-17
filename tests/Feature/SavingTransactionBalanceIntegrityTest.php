<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Services\SavingTransactionSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-saldo-'.uniqid(),
        'name' => 'Koperasi Saldo',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Saldo',
        'member_number' => 'M-SALDO-1',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUKA-SALDO',
        'minimum_amount' => 10000,
        'is_active' => true,
    ]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    $this->account = SavingAccount::updateOrCreate(
        ['member_id' => $member->id, 'saving_type_id' => $savingType->id],
        [
            'cooperative_id' => $cooperative->id,
            'account_number' => 'ACC-SALDO-1',
            'balance' => 0,
            'total_deposits' => 0,
            'total_withdrawals' => 0,
        ],
    );

    $this->pendingDeposit = fn (): SavingTransaction => SavingTransaction::create([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $this->account->id,
        'payment_method_id' => $paymentMethod->id,
        'transaction_type' => 'sukarela',
        'amount' => 20000,
        'balance_before' => 0,
        'balance_after' => 0,
        'confirmation_status' => 'pending',
        'reference_number' => 'TRX'.uniqid(),
        'transaction_date' => now()->toDateString(),
    ]);

    $this->service = app(SavingTransactionSettlementService::class);
});

it('tidak kehilangan saldo saat beberapa transaksi dikonfirmasi dalam detik yang sama', function (): void {
    $this->freezeSecond();

    $transactions = [($this->pendingDeposit)(), ($this->pendingDeposit)(), ($this->pendingDeposit)()];

    foreach ($transactions as $transaction) {
        $this->service->settle($transaction);
    }

    expect((float) $this->account->fresh()->balance)->toBe(60000.0)
        ->and((float) $transactions[2]->fresh()->balance_before)->toBe(40000.0);
});

it('memakai saldo rekening, bukan saldo transaksi terakhir', function (): void {
    $this->service->settle(($this->pendingDeposit)());
    $this->account->fresh()->update(['balance' => 5000]);

    $this->service->settle(($this->pendingDeposit)());

    expect((float) $this->account->fresh()->balance)->toBe(25000.0);
});

it('membatalkan hanya nominal transaksi dari saldo rekening', function (): void {
    $transaction = $this->service->settle(($this->pendingDeposit)());
    $this->account->fresh()->update(['balance' => 50000]);

    $this->service->cancelLastConfirmed($transaction, 'Salah input');

    expect((float) $this->account->fresh()->balance)->toBe(30000.0);
});

it('menolak pembatalan setoran yang membuat saldo negatif', function (): void {
    $transaction = $this->service->settle(($this->pendingDeposit)());
    $this->account->fresh()->update(['balance' => 5000]);

    expect(fn () => $this->service->cancelLastConfirmed($transaction, 'Salah input'))
        ->toThrow(RuntimeException::class)
        ->and((float) $this->account->fresh()->balance)->toBe(5000.0)
        ->and($transaction->fresh()->confirmation_status)->toBe('confirmed');
});

it('mengunci baris transaksi sebelum mengubah statusnya', function (string $method): void {
    $transaction = ($this->pendingDeposit)();

    DB::enableQueryLog();
    $method === 'settle'
        ? $this->service->settle($transaction)
        : $this->service->rejectPending($transaction, 'Bukti tidak valid');

    $lockedTransaction = collect(DB::getQueryLog())->contains(
        fn (array $query): bool => str_contains($query['query'], 'from `saving_transactions`')
            && str_contains($query['query'], 'for update'),
    );

    expect($lockedTransaction)->toBeTrue();
})->with(['settle', 'rejectPending']);

it('menolak konfirmasi transaksi yang sudah ditolak atau dibatalkan', function (string $status): void {
    $transaction = ($this->pendingDeposit)();
    $transaction->update(['confirmation_status' => $status]);

    expect(fn () => $this->service->settle($transaction))
        ->toThrow(RuntimeException::class, 'Pending');

    expect((float) $this->account->refresh()->balance)->toBe(0.0)
        ->and($transaction->refresh()->confirmation_status)->toBe($status);
})->with(['rejected', 'cancelled']);
