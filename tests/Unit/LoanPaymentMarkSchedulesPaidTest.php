<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\LoanSchedule;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Settlement\LoanPaymentSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('menandai jadwal angsuran lunas dan menyelesaikan pinjaman jika semua lunas', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-loan-mark-'.$suffix,
        'name' => 'Koperasi Loan Mark',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $admin = User::factory()->create(['cooperative_id' => $cooperative->id]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Loan',
        'member_number' => 'M-LM-'.$suffix,
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $loanType = LoanType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Pinjaman Usaha',
        'code' => 'PU-'.$suffix,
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

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $loan = Loan::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'loan_type_id' => $loanType->id,
        'member_bank_account_id' => $bank->id,
        'loan_number' => 'LOAN-MARK-'.$suffix,
        'amount' => 200000,
        'interest_rate' => 1,
        'admin_fee' => 0,
        'term_months' => 2,
        'total_loan_amount' => 204000,
        'status' => 'active',
        'application_date' => now()->toDateString(),
        'purpose' => 'Usaha',
    ]);

    $schedule1 = LoanSchedule::create([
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

    $schedule2 = LoanSchedule::create([
        'cooperative_id' => $cooperative->id,
        'loan_id' => $loan->id,
        'installment_number' => 2,
        'due_date' => now()->addMonths(2)->toDateString(),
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

    $this->actingAs($admin);

    $result = app(LoanPaymentSettlementService::class)->markSchedulesPaid(
        [$schedule1, $schedule2],
        [
            'payment_date' => now()->toDateString(),
            'payment_method_id' => $paymentMethod->id,
            'notes' => 'Pelunasan admin',
        ],
        $admin->id,
    );

    expect($result['paid_count'])->toBe(2)
        ->and($result['already_paid_count'])->toBe(0)
        ->and($result['total_amount'])->toBe(204000.0)
        ->and($schedule1->refresh()->status)->toBe('paid')
        ->and($schedule2->refresh()->status)->toBe('paid')
        ->and($loan->refresh()->status)->toBe('completed')
        ->and(LoanPayment::query()->where('loan_id', $loan->id)->count())->toBe(2);
});
