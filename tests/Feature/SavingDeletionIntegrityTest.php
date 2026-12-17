<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-hapus-'.uniqid(),
        'name' => 'Koperasi Hapus',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Hapus',
        'member_number' => 'M-HAPUS-1',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUKA-HAPUS',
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
        ['member_id' => $member->id, 'saving_type_id' => $this->savingType->id],
        [
            'cooperative_id' => $cooperative->id,
            'account_number' => 'ACC-HAPUS-1',
            'balance' => 0,
            'total_deposits' => 0,
            'total_withdrawals' => 0,
        ],
    );

    $this->transaction = fn (string $status, array $overrides = []): SavingTransaction => SavingTransaction::create([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $this->account->id,
        'payment_method_id' => $paymentMethod->id,
        'transaction_type' => 'sukarela',
        'amount' => 20000,
        'balance_before' => 0,
        'balance_after' => 0,
        'confirmation_status' => $status,
        'reference_number' => 'TRX'.uniqid(),
        'transaction_date' => now()->toDateString(),
        ...$overrides,
    ]);

    $this->obligation = fn (): SavingObligation => SavingObligation::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $this->savingType->id,
        'period_year' => 2026,
        'period_month' => 1,
        'status' => 'pending',
    ]);

    $bankAccount = MemberBankAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'bank_name' => 'BRI',
        'account_number' => '1234567890',
        'account_holder_name' => 'Anggota Hapus',
        'is_active' => true,
    ]);

    $this->withdrawal = fn (string $status): SavingWithdrawal => SavingWithdrawal::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_account_id' => $this->account->id,
        'member_bank_account_id' => $bankAccount->id,
        'amount' => 10000,
        'status' => $status,
        'request_date' => now()->toDateString(),
    ]);
});

it('menolak penghapusan transaksi terkonfirmasi, baik hapus biasa maupun permanen', function (): void {
    $transaction = ($this->transaction)('confirmed');

    expect($transaction->delete())->toBeFalse()
        ->and($transaction->forceDelete())->toBeFalse();

    $this->assertNotSoftDeleted($transaction);
});

it('tetap mengizinkan penghapusan transaksi yang belum memengaruhi saldo', function (string $status): void {
    $transaction = ($this->transaction)($status);

    $transaction->delete();

    $this->assertSoftDeleted($transaction);
})->with(['pending', 'rejected']);

it('hanya menolak penghapusan penarikan yang sudah dicairkan', function (): void {
    $disbursed = ($this->withdrawal)('disbursed');
    $requested = ($this->withdrawal)('requested');

    expect($disbursed->delete())->toBeFalse()
        ->and($disbursed->forceDelete())->toBeFalse();

    $requested->delete();

    $this->assertNotSoftDeleted($disbursed);
    $this->assertSoftDeleted($requested);
});

it('menolak penghapusan tagihan yang sudah dibayar atau sedang dibayar', function (string $status): void {
    $obligation = ($this->obligation)();
    $transaction = ($this->transaction)($status, ['saving_obligation_id' => $obligation->id]);

    expect($obligation->delete())->toBeFalse()
        ->and($obligation->forceDelete())->toBeFalse();

    $this->assertNotSoftDeleted($obligation);
    $this->assertDatabaseHas('saving_transactions', ['id' => $transaction->id]);
})->with(['pending', 'confirmed']);

it('tetap mengizinkan penghapusan tagihan tanpa pembayaran', function (): void {
    $obligation = ($this->obligation)();

    $obligation->delete();

    $this->assertSoftDeleted($obligation);
});

it('menolak penghapusan rekening yang bersaldo atau punya riwayat uang', function (): void {
    $this->account->update(['balance' => 50000]);
    expect($this->account->delete())->toBeFalse();

    $this->account->update(['balance' => 0]);
    ($this->transaction)('confirmed');

    expect($this->account->delete())->toBeFalse()
        ->and($this->account->forceDelete())->toBeFalse();

    $this->assertNotSoftDeleted($this->account);
});

it('tetap mengizinkan penghapusan rekening kosong', function (): void {
    $this->account->delete();

    $this->assertSoftDeleted($this->account);
});

it('menolak penghapusan jenis simpanan yang masih menyimpan saldo', function (): void {
    $this->account->update(['balance' => 50000]);

    expect($this->savingType->delete())->toBeFalse()
        ->and($this->savingType->forceDelete())->toBeFalse();

    $this->assertNotSoftDeleted($this->savingType);
});

it('menonaktifkan jenis simpanan tanpa saldo boleh, tetapi tidak dihapus permanen selagi punya rekening', function (): void {
    expect($this->savingType->forceDelete())->toBeFalse();

    $this->savingType->delete();

    $this->assertSoftDeleted($this->savingType);
    $this->assertDatabaseHas('saving_accounts', ['id' => $this->account->id]);
});
