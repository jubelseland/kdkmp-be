<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\User;
use App\Services\SavingWithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('mencairkan penarikan, mengurangi saldo, dan mencatat transaksi confirmed', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-wd-admin-'.$suffix,
        'name' => 'Koperasi WD Admin',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $admin = User::factory()->create(['cooperative_id' => $cooperative->id]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota WD',
        'member_number' => 'M-WD-A-'.$suffix,
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUKA-'.$suffix,
        'minimum_amount' => 10000,
        'is_withdrawable' => true,
        'is_active' => true,
    ]);

    $account = SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $savingType->id,
        'account_number' => 'ACC-WD-A-'.$suffix,
        'balance' => 100000,
        'total_deposits' => 100000,
        'total_withdrawals' => 0,
    ]);

    $bankAccount = MemberBankAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'bank_name' => 'BRI',
        'account_number' => '1234567890',
        'account_holder_name' => 'Anggota WD',
        'is_active' => true,
        'is_primary' => true,
    ]);

    PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $withdrawal = SavingWithdrawal::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_account_id' => $account->id,
        'member_bank_account_id' => $bankAccount->id,
        'amount' => 25000,
        'reason' => 'Kebutuhan',
        'status' => 'approved',
        'request_date' => now()->toDateString(),
        'approval_date' => now(),
        'approved_by' => $admin->id,
        'bank_reference_number' => 'WD-REF-'.$suffix,
    ]);

    $this->actingAs($admin);

    app(SavingWithdrawalService::class)->disburse($withdrawal, [
        'disbursement_method' => 'cash',
    ], $admin->id);

    expect($withdrawal->refresh()->status)->toBe('disbursed')
        ->and((float) $account->refresh()->balance)->toBe(75000.0)
        ->and((float) $account->total_withdrawals)->toBe(25000.0)
        ->and(SavingTransaction::query()->where('saving_account_id', $account->id)->count())->toBe(1);

    $trx = SavingTransaction::query()->where('saving_account_id', $account->id)->first();

    expect($trx->confirmation_status)->toBe('confirmed')
        ->and($trx->transaction_type)->toBe('penarikan')
        ->and((float) $trx->amount)->toBe(25000.0);
});
