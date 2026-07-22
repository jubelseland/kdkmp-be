<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Loan;
use App\Models\LoanSchedule;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Services\LoanAdminService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('menyelesaikan pinjaman aktif dan menandai semua angsuran pending sebagai lunas', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-loan-admin-'.$suffix,
        'name' => 'Koperasi Loan Admin',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota',
        'member_number' => 'M-LA-'.$suffix,
        'membership_status' => 'active',
        'phone' => '08123',
    ]);

    $loanType = LoanType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Pinjaman',
        'code' => 'P-'.$suffix,
        'min_amount' => 100000,
        'max_amount' => 5000000,
        'interest_rate' => 1,
        'admin_fee' => 0,
        'provision_fee_type' => 'nominal',
        'provision_fee_value' => 0,
        'other_fee_type' => 'nominal',
        'other_fee_value' => 0,
        'penalty_rate' => 0,
        'required_documents' => [],
        'is_active' => true,
    ]);

    $bank = MemberBankAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'bank_name' => 'BRI',
        'account_number' => '123',
        'account_holder_name' => 'Anggota',
        'is_active' => true,
        'is_primary' => true,
    ]);

    $loan = Loan::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'loan_type_id' => $loanType->id,
        'member_bank_account_id' => $bank->id,
        'loan_number' => 'LOAN-A-'.$suffix,
        'amount' => 200000,
        'interest_rate' => 1,
        'admin_fee' => 0,
        'term_months' => 2,
        'total_loan_amount' => 204000,
        'status' => 'active',
        'application_date' => now()->toDateString(),
        'purpose' => 'Usaha',
    ]);

    LoanSchedule::create([
        'cooperative_id' => $cooperative->id,
        'loan_id' => $loan->id,
        'installment_number' => 1,
        'due_date' => now()->addMonth()->toDateString(),
        'principal_amount' => 100000,
        'interest_amount' => 2000,
        'total_amount' => 102000,
        'paid_amount' => 0,
        'remaining_amount' => 102000,
        'status' => 'pending',
        'penalty_fee' => 0,
        'penalty_paid' => 0,
        'penalty_remaining' => 0,
    ]);

    $completed = app(LoanAdminService::class)->complete($loan, 'Lunas dipercepat');

    expect($completed->status)->toBe('completed')
        ->and($completed->notes)->toBe('Lunas dipercepat')
        ->and($loan->loanSchedules()->where('status', 'pending')->count())->toBe(0)
        ->and($loan->loanSchedules()->where('status', 'paid')->count())->toBe(1);
});
