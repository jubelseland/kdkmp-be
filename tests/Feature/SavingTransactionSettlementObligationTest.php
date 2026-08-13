<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Services\SavingTransactionSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('memperbarui tagihan wajib setelah transaksi dikonfirmasi', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-settle-oblg-'.uniqid(),
        'nik' => '6300000000'.substr(uniqid(), -3),
        'name' => 'Koperasi Settle Obligation',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK-SETTLE',
        'minimum_amount' => 20000,
        'is_active' => true,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201010101890002',
        'full_name' => 'Anggota Settle',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '08123456789',
        'membership_status' => 'active',
    ]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Transfer Test',
        'type' => 'bank_transfer',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $account = SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $savingType->id,
        'account_number' => 'ACC-SETTLE-1',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    $obligation = SavingObligation::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $savingType->id,
        'period_year' => 2026,
        'period_month' => 7,
        'obligated_amount' => 20000,
        'paid_amount' => 0,
        'remaining_amount' => 20000,
        'status' => 'pending',
        'is_release' => true,
    ]);

    $transaction = SavingTransaction::create([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $account->id,
        'saving_obligation_id' => $obligation->id,
        'payment_method_id' => $paymentMethod->id,
        'transaction_type' => 'pokok',
        'amount' => 20000,
        'balance_before' => 0,
        'balance_after' => 0,
        'confirmation_status' => 'pending',
        'reference_number' => 'TRXSETTLEOBLG1',
        'description' => 'Bayar simpanan wajib',
        'transaction_date' => now()->toDateString(),
    ]);

    app(SavingTransactionSettlementService::class)->settle($transaction);

    $obligation->refresh();
    $transaction->refresh();

    expect($transaction->confirmation_status)->toBe('confirmed')
        ->and((float) $obligation->paid_amount)->toBe(20000.0)
        ->and((float) $obligation->remaining_amount)->toBe(0.0)
        ->and($obligation->status)->toBe('paid')
        ->and($obligation->paid_off_date)->not->toBeNull();
});
