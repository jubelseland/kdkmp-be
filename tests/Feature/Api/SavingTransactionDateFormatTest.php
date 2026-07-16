<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-trx-date-'.uniqid(),
        'name' => 'Koperasi Trx Date',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Trx Date',
        'member_number' => 'M-TRX-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $savingType = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK-TRXDATE',
        'minimum_amount' => 20000,
        'is_active' => true,
    ]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer Test',
        'type' => 'bank_transfer',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $this->savingAccount = SavingAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $savingType->id,
        'account_number' => 'ACC-TRXDATE-1',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    $this->transaction = SavingTransaction::create([
        'cooperative_id' => $this->cooperative->id,
        'saving_account_id' => $this->savingAccount->id,
        'payment_method_id' => $paymentMethod->id,
        'transaction_type' => 'pokok',
        'amount' => 20000,
        'balance_before' => 0,
        'balance_after' => 0,
        'confirmation_status' => 'pending',
        'reference_number' => 'TRXDATEFORMAT1',
        'description' => 'Pembayaran tagihan wajib',
        'transaction_date' => '2026-07-17',
    ]);
});

it('mengembalikan transaction_date sebagai string tanggal Y-m-d di daftar transaksi', function () {
    $response = $this->actingAs($this->user)
        ->getJson('/api/savings/transactions');

    $response->assertSuccessful();
    $response->assertJsonPath('data.transactions.0.transaction_date', '2026-07-17');
});

it('mengembalikan transaction_date sebagai string tanggal Y-m-d di detail transaksi', function () {
    $response = $this->actingAs($this->user)
        ->getJson('/api/savings/transactions/'.$this->transaction->id);

    $response->assertSuccessful();
    $response->assertJsonPath('data.transaction_date', '2026-07-17');
});
